<?php

namespace Typefoundry\Letterpress\Email;

/**
 * The sample data of an e-mail class for the preview and the export: EmailPreviewInterface (previewProps()),
 * EmailScenariosInterface (previewScenarios(), the edge cases over previewProps()) and EmailSubstitutionsInterface
 * (previewSubstitutions(), the substitutions of a recipient, as the mail service fills them).
 *
 * A class with the static methods and without the interfaces works too, as in React Email.
 */
final class EmailPreview
{
    public const METHOD = 'previewProps';
    public const SCENARIOS_METHOD = 'previewScenarios';
    public const SUBSTITUTIONS_METHOD = 'previewSubstitutions';

    /**
     * @param class-string $class
     */
    public static function has(string $class): bool
    {
        if (TemplateEmail::is($class)) {
            return true;
        }

        return is_a($class, EmailPreviewInterface::class, true) || self::hasStatic($class, self::METHOD);
    }

    /**
     * The names of the scenarios of previewScenarios(); none without it.
     *
     * @param class-string $class
     *
     * @return list<string>
     */
    public static function scenarios(string $class): array
    {
        if (TemplateEmail::is($class)) {
            return [];
        }

        return array_map('strval', array_keys(self::scenarioProps($class)));
    }

    /**
     * @param class-string $class
     * @param string|null  $scenario a name of previewScenarios(); null: previewProps() as it is
     *
     * @throws \LogicException           the class has no previewProps()
     * @throws \InvalidArgumentException no such scenario
     */
    public static function create(string $class, ?string $scenario = null): object
    {
        if (TemplateEmail::is($class)) {
            return TemplateEmail::create($class);
        }
        if (!self::has($class)) {
            throw new \LogicException(\sprintf('Implement %s in %s: its static %s() returns the arguments of its constructor for the preview.', EmailPreviewInterface::class, $class, self::METHOD));
        }

        /** @var array<array-key, mixed> $props */
        $props = $class::{self::METHOD}();
        if (null !== $scenario) {
            $scenarios = self::scenarioProps($class);
            if (!isset($scenarios[$scenario])) {
                throw new \InvalidArgumentException(\sprintf('No preview scenario "%s" in %s::%s(): "%s".', $scenario, $class, self::SCENARIOS_METHOD, implode('", "', array_keys($scenarios))));
            }
            self::checkArguments($class, $scenario, $scenarios[$scenario]);
            // Over the data of previewProps(): only what the scenario changes
            $props = array_replace($props, $scenarios[$scenario]);
        }

        return new $class(...$props);
    }

    /**
     * @param class-string $class
     *
     * @return array<string, array<array-key, mixed>>
     */
    private static function scenarioProps(string $class): array
    {
        if (!is_a($class, EmailScenariosInterface::class, true) && !self::hasStatic($class, self::SCENARIOS_METHOD)) {
            return [];
        }

        /** @var array<string, array<array-key, mixed>> $scenarios */
        $scenarios = $class::{self::SCENARIOS_METHOD}();

        return $scenarios;
    }

    /**
     * The substitutions of a recipient of previewSubstitutions(); none without it.
     *
     * @param class-string $class
     *
     * @return array<string, mixed>
     */
    public static function substitutions(string $class): array
    {
        if (TemplateEmail::is($class)) {
            return [];
        }
        if (!is_a($class, EmailSubstitutionsInterface::class, true) && !self::hasStatic($class, self::SUBSTITUTIONS_METHOD)) {
            return [];
        }

        /** @var array<string, mixed> $substitutions */
        $substitutions = $class::{self::SUBSTITUTIONS_METHOD}();

        return $substitutions;
    }

    /**
     * @param class-string $class
     */
    private static function hasStatic(string $class, string $method): bool
    {
        return method_exists($class, $method) && (new \ReflectionMethod($class, $method))->isStatic();
    }

    /**
     * A scenario names the arguments of the constructor: a typo would be a bare "Unknown named parameter".
     *
     * @param class-string            $class
     * @param array<array-key, mixed> $props
     */
    private static function checkArguments(string $class, string $scenario, array $props): void
    {
        $parameters = array_map(
            static fn (\ReflectionParameter $parameter): string => $parameter->getName(),
            (new \ReflectionClass($class))->getConstructor()?->getParameters() ?? [],
        );
        $unknown = array_diff(array_filter(array_keys($props), 'is_string'), $parameters);
        if ([] !== $unknown) {
            throw new \InvalidArgumentException(\sprintf('The preview scenario "%s" of %s::%s() changes "%s": not an argument of its constructor ("%s").', $scenario, $class, self::SCENARIOS_METHOD, implode('", "', $unknown), implode('", "', $parameters)));
        }
    }
}
