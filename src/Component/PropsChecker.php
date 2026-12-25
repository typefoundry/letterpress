<?php

namespace Typefoundry\Letterpress\Component;

use Typefoundry\Letterpress\Inspection\Lint\WarningCollector;

/**
 * Catches the mistakes in the props of a <…> tag that would pass silently:
 * - a prop the component does not have becomes an HTML attribute of its root tag: <Column columns="3">,
 *   <Button background-color="...">. The built-in components warn of every name that is not an HTML attribute,
 *   the ones of the application of the names close to their props and of camelCase ones (not HTML);
 * - a string for a true/false prop: stack="false" is the string "false", which is true. It is taken as false,
 *   with a warning: write :stack="false".
 *
 * @internal
 */
final class PropsChecker
{
    /** Attributes that a root tag of a component may take: they are not mistakes */
    private const HTML_ATTRIBUTES = [
        'id', 'class', 'style', 'title', 'lang', 'dir', 'role', 'hidden', 'tabindex', 'name', 'type', 'value',
        'align', 'valign', 'width', 'height', 'bgcolor', 'background', 'border', 'cellpadding', 'cellspacing',
        'colspan', 'rowspan', 'nowrap', 'src', 'alt', 'href', 'target', 'rel', 'start', 'reversed', 'translate',
        // <Meta>
        'content', 'property', 'http-equiv', 'charset',
    ];

    private const FALSE_STRINGS = ['false', '0', '', 'no', 'off'];

    /** @var array<string, list<string>>|null built-in component → its props */
    private static ?array $builtinProps = null;

    public function __construct(
        private readonly WarningCollector $warnings,
    ) {
    }

    /**
     * @param array<string, mixed> $props        the given props
     * @param list<string>         $booleanNames the props that are true or false
     *
     * @return array<string, mixed> the props with "false" / "true" strings of $booleanNames made bool
     */
    public function booleans(string $component, array $props, array $booleanNames): array
    {
        foreach ($booleanNames as $name) {
            if (!\array_key_exists($name, $props) || !\is_string($props[$name]) && !$props[$name] instanceof \Stringable) {
                continue;
            }
            $value = (string) $props[$name];
            $props[$name] = !\in_array(strtolower(trim($value)), self::FALSE_STRINGS, true);
            // stack="false", stack="true": the way to write it, as in HTML; the other strings are a mistake
            if (\in_array(strtolower(trim($value)), ['true', 'false'], true)) {
                continue;
            }
            $this->warnings->add(
                \sprintf(
                    '<%s %s="%s">: "%s" is a string, the prop takes true or false; it is taken as %s',
                    $component,
                    $name,
                    $value,
                    $value,
                    $props[$name] ? 'true' : 'false',
                ),
                \sprintf('Write %1$s="%2$s", or just %1$s for true and no%1$s for false.', $name, $props[$name] ? 'true' : 'false'),
            );
        }

        return $props;
    }

    /**
     * @param list<string> $attributeNames the given props that are not props of the component
     * @param list<string> $propNames      the props of the component
     * @param bool         $builtin        every name that is not an HTML attribute is a mistake
     * @param list<string> $offFlags       nostack: the flags on by default, as they are turned off
     */
    public function attributes(string $component, array $attributeNames, array $propNames, bool $builtin, array $offFlags = []): void
    {
        $propNames = [...$propNames, ...$offFlags];
        foreach ($attributeNames as $name) {
            $name = (string) $name;
            if (self::isHtmlAttribute($name)) {
                continue;
            }
            $close = self::closeProp($name, $propNames);
            if (!$builtin && null === $close && strtolower($name) === $name) {
                continue;
            }

            $owners = $builtin ? self::ownersOf($name, $component) : [];
            $hint = match (true) {
                'variant' === $name => \sprintf('The theme has no variants of <%s>: add them to its "variants".', $component),
                \in_array($name, $offFlags, true) => \sprintf('Write it without a value: <%s %s>, or %s="false".', $component, $name, substr($name, 2)),
                null !== $close => \sprintf('Did you mean %s?', PropsResolver::templateName($close)),
                [] !== $owners => \sprintf(
                    'It is a prop of %s.',
                    implode(', ', array_map(static fn (string $owner): string => '<'.$owner.'>', $owners)),
                ),
                default => '',
            };
            if (null === $close && 1 === preg_match('/^(?:colou?r|font|margin|padding|border|text|line|letter|background|display|radius|align|style)/i', $name)) {
                // Not a prop of the tag, whatever its props are
                $hint = 'The look is CSS: class="name" and .name { … } in the CSS of the theme or of a <Style>.';
            } elseif ([] !== $propNames) {
                $hint = trim($hint.' '.\sprintf('The props of <%s>: %s.', $component, implode(', ', array_map(PropsResolver::templateName(...), $propNames))));
            }

            $this->warnings->add(
                \sprintf('<%s> has no prop "%s": it is put into the HTML as an attribute', $component, PropsResolver::templateName($name)),
                $hint,
            );
        }
    }

    private static function isHtmlAttribute(string $name): bool
    {
        $name = strtolower($name);

        return \in_array($name, self::HTML_ATTRIBUTES, true)
            || str_starts_with($name, 'data-')
            || str_starts_with($name, 'aria-');
    }

    /**
     * mobile-width → mobileWidth, padding-left → padding, backgroundColor → background, colspn → ...
     *
     * @param list<string> $propNames
     */
    private static function closeProp(string $name, array $propNames): ?string
    {
        $normalized = self::normalize($name);
        $best = null;
        $bestDistance = 3;
        foreach ($propNames as $prop) {
            $prop = (string) $prop;
            $normalizedProp = self::normalize($prop);
            if ($normalizedProp === $normalized) {
                return $prop;
            }
            if (\strlen($normalizedProp) >= 4 && str_starts_with($normalized, $normalizedProp)) {
                $best = $prop;
                $bestDistance = 0;

                continue;
            }
            if (\strlen($normalized) >= 4) {
                $distance = levenshtein($normalized, $normalizedProp);
                if ($distance < $bestDistance) {
                    $best = $prop;
                    $bestDistance = $distance;
                }
            }
        }

        return $best;
    }

    /**
     * @return list<string> the other built-in components with this prop
     */
    private static function ownersOf(string $name, string $component): array
    {
        $owners = [];
        foreach (self::builtinProps() as $builtin => $props) {
            if ($builtin !== $component && \in_array($name, $props, true)) {
                $owners[] = $builtin;
            }
        }

        return $owners;
    }

    /**
     * @return array<string, list<string>>
     */
    private static function builtinProps(): array
    {
        if (null !== self::$builtinProps) {
            return self::$builtinProps;
        }

        // The public properties of the classes of the built-in components
        self::$builtinProps = [];
        // The core components only: a prop of a block is no hint for a mistyped one
        foreach (BuiltinComponents::classes() as $name => $class) {
            self::$builtinProps[$name] = array_map(
                static fn (\ReflectionProperty $property): string => $property->getName(),
                array_filter((new \ReflectionClass($class))->getProperties(\ReflectionProperty::IS_PUBLIC), static fn (\ReflectionProperty $property): bool => !$property->isStatic()),
            );
            self::$builtinProps[$name] = array_values(self::$builtinProps[$name]);
        }

        return self::$builtinProps;
    }

    private static function normalize(string $name): string
    {
        return strtolower(str_replace(['-', '_', ':'], '', $name));
    }
}
