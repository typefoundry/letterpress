<?php

namespace Typefoundry\Letterpress\Component;

/**
 * Context of a <…> component: the variables of its template and of its body.
 *
 * - A component with a class: mount() takes the props of its arguments, the public properties take the props
 *   of their names, the rest goes to "attributes". The public properties and "this" are the variables.
 * - An anonymous component: all the props are variables, the scalar ones are "attributes" too.
 *
 * The body of the component (the content between its tags) sees the variables of the template it is written in
 * first (OuterScopeNode): {% for row in rows %}<Column>{{ row.title }} is the row of the loop. What only the
 * component has is seen too. "outerScope" has the outer variables as they were.
 */
final class ComponentContextFactory
{
    /** Names of the props given to an anonymous component, for {% props %} */
    public const PASSED_PROPS_VARIABLE = '__email_component_props';

    public function __construct(
        private readonly ComponentRegistry $registry,
        private readonly ComponentFactoryInterface $factory = new ConstructorComponentFactory(),
    ) {
    }

    public function getMetadata(string $name): ComponentMetadata
    {
        return $this->registry->get($name);
    }

    public function getTemplate(string $name): string
    {
        return $this->registry->get($name)->template;
    }

    /**
     * The props of a component with a class: the arguments of mount() and the public properties it can set,
     * name → whether it is bool. Null for an anonymous component: its props are in its {% props %}.
     *
     * @return array<string, bool>|null
     */
    public function classProps(string $name): ?array
    {
        $class = $this->registry->get($name)->class;

        return null === $class ? null : PropsMounter::propsOf($class);
    }

    public function ofObject(object $component): ComponentMetadata
    {
        return $this->registry->ofObject($component);
    }

    /**
     * @param array<string, mixed> $props
     * @param array<string, mixed> $outerContext
     * @param object|null          $object       the component itself, made by the application: {{ block }}
     *
     * @return array<string, mixed>
     */
    public function create(string $name, array $props, array $outerContext, ?object $object = null): array
    {
        $metadata = $this->registry->get($name);

        if (null === $metadata->class) {
            $variables = $props;
            // {% props %} looks at these, not at the outer variables of the same name
            $variables[self::PASSED_PROPS_VARIABLE] = array_map('strval', array_keys($props));
            $attributes = array_filter(
                $props,
                static fn (mixed $value): bool => \is_scalar($value) || $value instanceof \Stringable,
            );
        } else {
            if (null !== $object) {
                $component = $object;
                $attributes = [];
                PropsMounter::checkRequired($name, $component);
            } else {
                $component = BuiltinComponents::isBuiltinClass($metadata->class)
                    ? new ($metadata->class)()
                    : PropsMounter::create($name, $metadata->class, $props, $this->factory);
                $attributes = PropsMounter::mount($name, $component, $props);
            }
            // From outside the class: the public properties only
            $variables = get_object_vars($component);
            // A built-in component is a frame: <Column> in the template of a component keeps its "this"
            if (!BuiltinComponents::isBuiltinClass($metadata->class)) {
                $variables['this'] = $component;
            } else {
                // A block reads its own methods as {{ component.total }}
                $variables['component'] = $component;
            }
            // Not the ones of an outer anonymous component
            $variables[self::PASSED_PROPS_VARIABLE] = null;
        }
        $variables['attributes'] = new ComponentAttributes($attributes);
        // The variables of the outer template as they were: {{ outerScope.this.total }} in the body of a component
        // with a class, whose "this" is the component
        $variables['outerScope'] = $outerContext;

        // An anonymous component keeps the outer "this": the body of <Section> inside the template
        // of a component with a class still sees that component
        return [...$outerContext, ...$variables];
    }
}
