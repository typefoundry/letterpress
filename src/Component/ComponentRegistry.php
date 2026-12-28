<?php

namespace Typefoundry\Letterpress\Component;

/**
 * Components by name, the first that has it:
 * 1. a component with a PHP class, registered with its #[AsEmailComponent];
 * 2. an anonymous component: "{anonymousTemplateDirectory}/{Name}.html.twig", ":" in the name is a subdirectory
 *    (<Layout:Header> → components/Layout/Header.html.twig);
 * 3. a fallback template (BuiltinComponents), when the anonymous one does not exist.
 */
final class ComponentRegistry
{
    /** @var array<string, ComponentMetadata> */
    private array $components = [];

    /** @var array<string, ComponentMetadata> */
    private array $resolved = [];

    /**
     * @param iterable<ComponentMetadata>  $components
     * @param array<string, string>        $fallbackTemplates name → template, BuiltinComponents::templates()
     * @param TemplateExistsInterface|null $templates         checks whether an anonymous template exists; without it a
     *                                                        fallback template always wins over an anonymous one
     * @param array<string, class-string>  $fallbackClasses   name → class of the built-in components
     * @param string                       $templateSuffix    of the template files of the engine: .html.twig, .blade.php
     */
    public function __construct(
        iterable $components = [],
        private readonly string $anonymousTemplateDirectory = 'components',
        private readonly array $fallbackTemplates = [],
        private readonly ?TemplateExistsInterface $templates = null,
        private readonly array $fallbackClasses = [],
        private readonly string $templateSuffix = '.html.twig',
    ) {
        foreach ($components as $component) {
            $this->add($component);
        }
    }

    public function add(ComponentMetadata $component): void
    {
        if (isset($this->components[$component->name])) {
            throw new \LogicException(\sprintf('E-mail component "%s" is registered twice: %s and %s', $component->name, $this->components[$component->name]->class ?? $this->components[$component->name]->template, $component->class ?? $component->template));
        }

        $this->components[$component->name] = $component;
        unset($this->resolved[$component->name]);
    }

    /**
     * @param class-string $class with #[AsEmailComponent]
     */
    public function addClass(string $class): void
    {
        $this->add(self::metadataOf($class, $this->anonymousTemplateDirectory, $this->templateSuffix));
    }

    /**
     * The component of an object printed in a template, {{ block }}: its class need not be registered.
     */
    public function ofObject(object $component): ComponentMetadata
    {
        $metadata = self::metadataOf($component::class, $this->anonymousTemplateDirectory, $this->templateSuffix);
        if (!isset($this->components[$metadata->name])) {
            $this->add($metadata);
        }
        $registered = $this->components[$metadata->name];
        if ($registered->class !== $component::class) {
            throw new \LogicException(\sprintf('E-mail component "%s" is %s, not %s: give one of them another name, #[AsEmailComponent(name: "…")]', $metadata->name, $registered->class ?? $registered->template, $component::class));
        }

        return $registered;
    }

    /**
     * Whether an object is a component: with #[AsEmailComponent], printed by {{ block }}.
     *
     * @phpstan-assert-if-true object $value
     */
    public static function isComponent(mixed $value): bool
    {
        static $classes = [];

        return \is_object($value) && $classes[$value::class] ??= [] !== (new \ReflectionClass($value))->getAttributes(AsEmailComponent::class);
    }

    /**
     * The components registered with a class or a template; the anonymous ones are found by get() on demand.
     *
     * @return array<string, ComponentMetadata> name → metadata
     */
    public function all(): array
    {
        return $this->components;
    }

    public function getAnonymousTemplateDirectory(): string
    {
        return $this->anonymousTemplateDirectory;
    }

    public function get(string $name): ComponentMetadata
    {
        if (isset($this->components[$name])) {
            return $this->components[$name];
        }

        if (isset($this->resolved[$name])) {
            return $this->resolved[$name];
        }

        $template = $this->anonymousTemplate($name);
        // A built-in component has a class: its props are its public properties
        $class = $template === ($this->fallbackTemplates[$name] ?? null) ? ($this->fallbackClasses[$name] ?? null) : null;

        // <Buton>: said so, with the names it may be a typo of, not "Unable to find template"
        if (null === $class && null !== $this->templates && !$this->templates->exists($template)) {
            throw new UnknownComponentException($name, $template, UnknownComponentException::suggest($name, [...array_keys($this->components), ...array_keys($this->fallbackTemplates)]));
        }

        return $this->resolved[$name] = new ComponentMetadata($name, $template, $class);
    }

    /**
     * @param class-string $class
     */
    public static function metadataOf(string $class, string $anonymousTemplateDirectory = 'components', string $templateSuffix = '.html.twig'): ComponentMetadata
    {
        $reflection = new \ReflectionClass($class);
        $attributes = $reflection->getAttributes(AsEmailComponent::class);
        if ([] === $attributes) {
            throw new \LogicException(\sprintf('Class "%s" has no #[%s]', $class, AsEmailComponent::class));
        }
        $attribute = $attributes[0]->newInstance();

        $name = $attribute->name ?? $reflection->getShortName();

        return new ComponentMetadata($name, $attribute->template ?? self::templateOf($name, $anonymousTemplateDirectory, $templateSuffix), $class);
    }

    /**
     * Button → components/Button.html.twig, Order:Item → components/Order/Item.html.twig (the suffix of the engine).
     */
    public static function templateOf(string $name, string $anonymousTemplateDirectory = 'components', string $templateSuffix = '.html.twig'): string
    {
        return \sprintf('%s/%s%s', $anonymousTemplateDirectory, str_replace(':', '/', $name), $templateSuffix);
    }

    private function anonymousTemplate(string $name): string
    {
        $template = self::templateOf($name, $this->anonymousTemplateDirectory, $this->templateSuffix);
        $fallback = $this->fallbackTemplates[$name] ?? null;

        if (null === $fallback || (null !== $this->templates && $this->templates->exists($template))) {
            return $template;
        }

        return $fallback;
    }
}
