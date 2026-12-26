<?php

namespace Typefoundry\Letterpress\Component;

use Typefoundry\Letterpress\Components\Main\Code;
use Typefoundry\Letterpress\Components\Main\Column;
use Typefoundry\Letterpress\Components\Main\Row;
use Typefoundry\Letterpress\Css\CssClassProps;
use Typefoundry\Letterpress\Inspection\Lint\WarningCollector;
use Typefoundry\Letterpress\Rendering\TextComponent;
use Typefoundry\Letterpress\Theme\ThemeChecker;
use Typefoundry\Letterpress\Theme\Themes;

/**
 * The props of a component as it is rendered, the same for every adapter (the Twig extension, ElementRenderer):
 * - resolve(): the defaults of the theme and of the boxes around, the variants, the classes of a box that are its
 *   props, the color a text takes from its classes inside a box with a color, the title of <Head> from the subject of
 *   the e-mail, the "true"/"false" strings of the bool props;
 * - check(): the given props the component does not have, the colors of a built-in component that are not of the
 *   theme. Both with warnings.
 *
 * @internal
 */
final class PropsPipeline
{
    /** The class of a code with a background of its own: <Code> does not give it lp-code-bg, the class of the dark rule */
    public const OWN_BACKGROUND = 'lp-code-own-bg';

    private readonly PropsChecker $checker;

    /**
     * @param (\Closure(string): ?array{0: string, 1: string})|null $frameworks the CSS the CSS frameworks make of a class
     */
    public function __construct(
        private readonly Themes $themes,
        private readonly WarningCollector $warnings,
        private ?CssClassProps $cssClasses = null,
        private ?\Closure $frameworks = null,
    ) {
        $this->checker = new PropsChecker($warnings);
    }

    public function setCssClassProps(?CssClassProps $cssClasses): void
    {
        $this->cssClasses = $cssClasses;
    }

    /**
     * @param (\Closure(string): ?array{0: string, 1: string})|null $frameworks
     */
    public function setFrameworks(?\Closure $frameworks): void
    {
        $this->frameworks = $frameworks;
    }

    public function checker(): PropsChecker
    {
        return $this->checker;
    }

    /** @var array<string, array{string, string, string}> the props that moved to CSS: the name, the CSS, Tailwind */
    private const CSS_SPACES = [
        'gap' => ['gap', 'gap: 8px 24px;', 'gap-md; two values are between the lines, then between the columns, one is both'],
        'mobileGap' => ['gap on phones', '@media (max-width: 600px) { .name { gap: 8px !important; } }', 'mobile:gap-sm'],
        'height' => ['height', 'height: 24px;', 'h-lg'],
        'mobileHeight' => ['height on phones', '@media (max-width: 600px) { .name { height: 16px !important; } }', 'mobile:h-md'],
        'width' => ['width', 'width: 440px; or width: 40%;', 'w-[440px], w-2/5'],
        'mobileWidth' => ['width on phones', '@media (max-width: 600px) { .name { width: 50% !important; } }', 'mobile:w-1/2'],
        'marginLeft' => ['room on the left', 'margin-left: 8.333%;', 'ml-[8.333%]'],
        'align' => ['alignment', 'text-align: center;', 'text-center'],
        'valign' => ['vertical alignment', 'vertical-align: middle;', 'align-middle'],
    ];

    /**
     * @param class-string|null        $class      null for a component of a template alone
     * @param array<string, mixed>     $props      the props given to the tag
     * @param array<string, mixed>     $scoped     the defaults the boxes around give: defaults="Button: big"
     * @param list<string>             $ancestors  the classes of the components around: .list .card of the stylesheets
     * @param bool                     $inColorBox inside a box with a color
     * @param array<string, bool>|null $classProps the props of the class, name → whether it is bool
     * @param object|null              $email      the e-mail: its subject is the title of <Head>
     *
     * @return array{props: array<string, mixed>, scoped: array<string, mixed>, attributes: array<string, mixed>}
     */
    public function resolve(string $name, ?string $class, array $props, array $scoped, array $ancestors, bool $inColorBox, ?array $classProps, ?object $email = null): array
    {
        if (null !== $classProps) {
            $props = $this->negations($name, $props, $classProps);
        }
        // The look of a built-in component is a class of the CSS: padding="24" of its tag is no prop of it, an
        // attribute of the HTML as any other
        $look = [];
        foreach ($props as $given => $value) {
            $internal = PropsResolver::internalName((string) $given);
            if (!\in_array($internal, BuiltinComponents::lookProps($class), true)) {
                continue;
            }
            unset($props[$given]);
            // The gaps and the height of a section: CSS too, not an attribute of the HTML (height="8" of a table)
            if (isset(self::CSS_SPACES[$internal]) && (!\in_array($internal, ['width', 'mobileWidth', 'align'], true) || \in_array($class, [Row::class, Column::class], true))) {
                $this->warnings->add(
                    \sprintf('<%s %s="%s">: the %s is CSS', $name, (string) $given, \is_scalar($value) ? (string) $value : '…', self::CSS_SPACES[$internal][0]),
                    \sprintf(
                        'Write class="name" and %s in the CSS of the theme or of a <Style>, or a class of Tailwind: %s.',
                        str_starts_with(self::CSS_SPACES[$internal][1], '@media') ? self::CSS_SPACES[$internal][1] : '.name { '.self::CSS_SPACES[$internal][1].' }',
                        self::CSS_SPACES[$internal][2],
                    ),
                );
                continue;
            }
            $look[(string) $given] = $value;
        }
        // style="…" of a built-in component: the look is CSS only
        if (BuiltinComponents::isBuiltinClass($class) && \array_key_exists('style', $props)) {
            $this->warnings->add(
                \sprintf('<%s style="%s">: the look is a class of the CSS, style is not taken', $name, \is_scalar($props['style']) ? (string) $props['style'] : '…'),
                'Write class="name" and .name { … } in the CSS of the theme or of a <Style>.',
            );
            unset($props['style']);
        }
        $resolved = PropsResolver::resolve(
            $this->themes->current(),
            $name,
            $props,
            $scoped,
            null !== $classProps ? array_map('strval', array_keys($classProps)) : null,
            // A Row reads its classes as the box of each column, as a box does: the columns of a row with one are
            // boxes of a grid
            BuiltinComponents::readsClasses($class) || Row::class === $class,
            $this->cssClasses,
            $ancestors,
            $this->frameworks,
            BuiltinComponents::sizeProps($class),
        );
        $props = $resolved['props'];
        // A Row reads its gap, width and alignment of its classes (the others are the box of each column): over the
        // defaults of the theme
        if (Row::class === $class) {
            $props = [...$props, ...PropsResolver::rowProps($this->themes->current(), (string) ($props['class'] ?? ''), $this->cssClasses, $ancestors, $this->frameworks)];
            // The classes of its columns the template gives: their widths of the CSS
            if (\is_array($props['widths'] ?? null)) {
                $sizes = PropsResolver::columnSizes($this->themes->current(), $props['widths'], $this->cssClasses, [...$ancestors, (string) ($props['class'] ?? '')], $this->frameworks);
                $props['widths'] = $sizes['widths'];
                $props['offsets'] = $sizes['offsets'];
                $props['mobileWidths'] = $sizes['mobileWidths'];
            }
        }

        // <Head> without a title: the subject of the e-mail; <Html> too, for the <head> it adds without a <Head>
        if (('Head' === $name || 'Html' === $name) && !\array_key_exists('title', $props) && null !== $email && method_exists($email, 'getSubject')) {
            $subject = $email->getSubject();
            if (\is_string($subject) && '' !== $subject) {
                $props['title'] = $subject;
            }
        }
        // Inside a box with a color, a text keeps the color its classes give
        if ($inColorBox && null !== $class && is_a($class, TextComponent::class, true) && !isset($props['color']) && \is_scalar($props['class'] ?? null)) {
            $props = [...PropsResolver::classColor(
                $this->themes->current(),
                (string) $props['class'],
                $this->cssClasses,
                $ancestors,
                $class::tag(),
                $this->frameworks,
            ), ...$props];
        }
        // A code with a background of its own (a class of the stylesheets or of Tailwind, a style) keeps it in the
        // dark mode: the dark rule of the theme is for the code of the background of the theme only
        $block = isset($props['block']) || isset($props['language']) || isset($props['code']);
        if (Code::class === $class && $this->ownBackground($props, $block ? 'pre' : 'code', $ancestors)) {
            $props['class'] = trim(((string) ($props['class'] ?? '')).' '.self::OWN_BACKGROUND);
        }
        foreach ($resolved['warnings'] as [$message, $hint]) {
            $this->warnings->add($message, $hint);
        }
        if (null !== $classProps) {
            $props = $this->checker->booleans($name, $props, array_keys(array_filter($classProps)));
        }

        return ['props' => $props, 'scoped' => $resolved['scoped'], 'attributes' => $look];
    }

    /**
     * no<prop> without a value is the bool prop false: <Row nostack> is <Row stack="false">; a prop or a variant of the theme of that name stays what it is.
     *
     * @param array<string, mixed> $props
     * @param array<string, bool>  $classProps
     *
     * @return array<string, mixed>
     */
    private function negations(string $component, array $props, array $classProps): array
    {
        foreach ($props as $given => $value) {
            $given = (string) $given;
            if (true !== $value || isset($classProps[$given]) || 1 !== preg_match('/^no-?([a-zA-Z]+)$/', $given, $match)
                || PropsResolver::hasVariant($this->themes->current(), $component, $given)) {
                continue;
            }
            foreach ($classProps as $prop => $bool) {
                if ($bool && strtolower($prop) === strtolower($match[1]) && !\array_key_exists($prop, $props)) {
                    unset($props[$given]);
                    $props[$prop] = false;
                    break;
                }
            }
        }

        return $props;
    }

    /**
     * The flags that are on by default as they are written in a template, to turn them off: stack → nostack.
     *
     * @param class-string  $class
     * @param array<string> $booleans
     *
     * @return list<string>
     */
    private static function offFlags(string $class, array $booleans): array
    {
        $defaults = (new \ReflectionClass($class))->getDefaultProperties();

        return array_values(array_map(
            static fn (string $prop): string => 'no'.$prop,
            array_filter($booleans, static fn (string $prop): bool => true === ($defaults[$prop] ?? null)),
        ));
    }

    /**
     * Whether the class or the style of a component gives it a background.
     *
     * @param array<string, mixed> $props
     * @param list<string>         $ancestors
     */
    private function ownBackground(array $props, string $tag, array $ancestors): bool
    {
        $class = \is_scalar($props['class'] ?? null) ? trim((string) $props['class']) : '';
        $style = \is_scalar($props['style'] ?? null) ? (string) $props['style'] : '';
        if (1 === preg_match('/(?:^|;)\s*background(?:-color)?\s*:/i', $style)) {
            return true;
        }
        if ('' === $class) {
            return false;
        }
        $theme = $this->themes->current();
        $own = [
            ...(null !== $this->cssClasses ? $this->cssClasses->propsOf($class, $ancestors, $tag, $theme) : []),
            ...PropsResolver::fromClasses($theme, $class, $this->frameworks)[0],
        ];

        return isset($own['background']) || isset($own['darkBackground']);
    }

    /**
     * After the props are given to the component: the ones it does not have (its HTML attributes) and, of a built-in
     * component, the colors that are not of the theme.
     *
     * @param class-string|null    $class
     * @param list<string>         $attributeNames the given props that are not props of the component
     * @param array<string, mixed> $props          the props given to the component
     * @param array<string, bool>  $classProps     the props of its class
     */
    public function check(string $name, ?string $class, array $attributeNames, array $props, array $classProps): void
    {
        // A built-in component: every unknown prop is reported, as it is easy to mistake one component for another
        $builtin = BuiltinComponents::isBuiltinClass($class);
        // The props of the look are no props of a tag: not offered
        $look = BuiltinComponents::lookProps($class);
        $names = array_values(array_filter(array_keys($classProps), static fn (string $prop): bool => !\in_array($prop, $look, true)));
        $this->checker->attributes($name, $attributeNames, $names, $builtin, null !== $class ? self::offFlags($class, array_intersect(array_keys(array_filter($classProps)), $names)) : []);
        if (!$builtin) {
            return;
        }
        foreach (ThemeChecker::COLOR_PROPS as $prop) {
            if (!isset($classProps[$prop]) || !\is_string($props[$prop] ?? null)) {
                continue;
            }
            $error = ThemeChecker::colorPropError($this->themes->current(), trim($props[$prop]));
            if ('' !== $error) {
                $this->warnings->add(
                    \sprintf('<%s class="…">: %s', $name, $error),
                    \sprintf('The colors of the theme "%s": %s; or a hex color, #4f46e5.', $this->themes->currentName(), implode(', ', array_keys($this->themes->current()->colors))),
                );
            }
        }
    }
}
