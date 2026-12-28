<?php

namespace Typefoundry\Letterpress\Component;

use Typefoundry\Letterpress\Css\CssClassProps;
use Typefoundry\Letterpress\Css\CssFrameworkInterface;
use Typefoundry\Letterpress\Rendering\Sizes;
use Typefoundry\Letterpress\Theme\Theme;

/**
 * The props of a component as the template writes them → the props of its class, in this order, each one over
 * the ones before:
 *
 * 1. the defaults of the theme: components: { '*': {...}, Button: {...} }, then the rule of the CSS of the name of the
 *    component as a class: .Button { border-radius: 999px; } (CssClassProps);
 * 2. the defaults of the boxes around: <Section defaults="Button: big; Text: muted">;
 * 3. the variants, from left to right: <Button outline big>, or variant="outline big"; of the component, or of
 *    every component ('*');
 * 4. the classes of a box that are props: of the stylesheets of the application (.step-card { padding: 12px; },
 *    CssClassProps), then of Tailwind: class="p-8 mobile:p-4 bg-soft rounded-xl border";
 * 5. the props of the tag.
 *
 * mobile:padding, dark:background are written with a prefix, as the classes of Tailwind; the class of the component
 * has them as mobilePadding, darkBackground. class and style are joined, the other props replaced.
 */
final class PropsResolver
{
    /** The prop that sets the defaults of the components inside */
    public const DEFAULTS = 'defaults';

    /** The prop that names variants: <Button variant="outline">, for a name given by an expression */
    public const VARIANT = 'variant';

    /** Every component, in components: and variants: of the theme and in defaults="" */
    public const ANY = '*';

    /** The prefixes of the props: mobile:padding → mobilePadding */
    public const PREFIXES = ['mobile', 'dark'];

    /** @var array<string, array{list<string>, string}> the props that were: name → the components, what to write */
    private const REMOVED_PROPS = [
        'rowGap' => [['Row'], 'The gaps are CSS: gap: 8px 24px; of a class, between the lines then between the columns.'],
        'row-gap' => [['Row'], 'The gaps are CSS: gap: 8px 24px; of a class, between the lines then between the columns.'],
        'span' => [['Column'], 'The width of a column is CSS: class="w-1/3", or width: 33.333%; of a class. The columns over 100% go to the next line.'],
        'offset' => [['Column'], 'The room on the left of a column is CSS: class="ml-[8.333%]", or margin-left: 8.333%; of a class.'],
        'mobileSpan' => [['Column', 'Row'], 'The width of a column on phones is CSS: class="mobile:w-1/2", or width: 50% !important; in @media (max-width: 600px); for every column of a row: .name .Column { … }.'],
        'mobileColumns' => [['Row'], 'The width of a column on phones is CSS: class="mobile:w-1/3" of each column, or @media (max-width: 600px) { .name .Column { width: 33.333% !important; } }.'],
        'stack' => [['Table'], 'It is cards now: <Table cards>, on phones each row is a card.'],
        'inline' => [['Row'], 'A row is of columns: links and badges are words of a <Text>, buttons and icons <Column>s with a width of the CSS; nostack keeps them side by side on phones.'],
        'wrap' => [['Row'], 'It was for <Row inline>. The columns stay side by side on phones with <Row nostack>.'],
        'nowrap' => [['Row'], 'It was for <Row inline>. The columns stay side by side on phones with <Row nostack>.'],
        'grid' => [['Row'], 'A row wraps its columns by itself when their widths are over 100%.'],
    ];

    /**
     * @param array<string, mixed>                                  $props     of the tag
     * @param array<string, list<string|array<string, mixed>>>      $scoped    the defaults of the boxes around: component → sets
     * @param list<string>|null                                     $known     the props of the class of the component; null for a template
     * @param CssClassProps|null                                    $css       the classes of the stylesheets of the application that are props
     * @param list<string>                                          $ancestors the classes of the components around, the closest last: .list .card
     * @param (\Closure(string): ?array{0: string, 1: string})|null $tailwind  the CSS the CSS frameworks make of a class: CssFrameworkInterface::declarationsOf()
     * @param list<string>                                          $sizes     its width and height props (SizedComponent)
     *
     * @return array{props: array<string, mixed>, scoped: array<string, list<string|array<string, mixed>>>, warnings: list<array{0: string, 1: string}>}
     */
    public static function resolve(Theme $theme, string $component, array $props, array $scoped = [], ?array $known = null, bool $box = false, ?CssClassProps $css = null, array $ancestors = [], ?\Closure $tailwind = null, array $sizes = []): array
    {
        $warnings = [];

        // The defaults for the components inside this one
        $inner = $scoped;
        if (\array_key_exists(self::DEFAULTS, $props)) {
            foreach (self::parseDefaults($props[self::DEFAULTS]) as $name => $sets) {
                $inner[$name] = [...$inner[$name] ?? [], ...$sets];
            }
            unset($props[self::DEFAULTS]);
        }

        $tag = [];
        foreach ($props as $name => $value) {
            $name = (string) $name;
            // mobilePadding: the camelCase of the class, written mobile:padding in a template
            if (1 === preg_match('/^(?:mobile|dark)[A-Z]/', $name)) {
                $instead = self::templateName($name);
                $warnings[] = [
                    \sprintf('<%s %s="...">: this prop is written %s', $component, $name, $instead),
                    \sprintf('Write %s.', $instead),
                ];
                continue;
            }
            $name = self::internalName($name);
            if (isset(self::REMOVED_PROPS[$name]) && null !== $known && \in_array($component, self::REMOVED_PROPS[$name][0], true)) {
                $warnings[] = [\sprintf('<%s %s="...">: there is no such prop', $component, $name), self::REMOVED_PROPS[$name][1]];
                continue;
            }
            // head-background: the prop headBackground, as an attribute of HTML is written
            // (mobile-width is not mobile:width: the versions of phones and of the dark mode keep their colon)
            if (str_contains($name, '-') && null !== $known && !\in_array($name, $known, true) && 1 !== preg_match('/^(?:mobile|dark)-/', $name)) {
                $camel = (string) preg_replace_callback('/-([a-z])/', static fn (array $m): string => strtoupper($m[1]), $name);
                $name = \in_array($camel, $known, true) ? $camel : $name;
            }
            $tag[$name] = $value;
        }

        // The variants: variant="a b", and the attributes without a value that are not props but variants
        $variants = [];
        if (\array_key_exists(self::VARIANT, $tag) && (null === $known || !\in_array(self::VARIANT, $known, true))) {
            array_push($variants, ...preg_split('/\s+/', trim((string) $tag[self::VARIANT])) ?: []);
            unset($tag[self::VARIANT]);
        }
        foreach ($tag as $name => $value) {
            if (true === $value && (null === $known || !\in_array($name, $known, true)) && null !== self::variant($theme, $component, $name)) {
                $variants[] = $name;
                unset($tag[$name]);
            }
        }

        $sets = [
            [$theme->components[self::ANY] ?? [], true],
            [$theme->components[$component] ?? [], false],
        ];
        // The defaults of the component in the CSS: a rule of its name as a class, .Button { border-radius: 999px; },
        // .hero .Button inside a box with the class hero; over components: of the theme, under the rest. No tag has
        // the class Button: the rest of the rule goes to the element of its class (CssClassProps::forInliner())
        if ($box && null !== $css) {
            $defaults = [];
            foreach ($css->propsOf($component, $ancestors, 'Button' === $component ? 'a' : 'td', $theme) as $name => $value) {
                if ((null === $known || \in_array($name, $known, true))
                    && (!\in_array($name, CssClassProps::SIZE_PROPS, true) || \in_array($name, $sizes, true))) {
                    $defaults[$name] = $value;
                }
            }
            $sets[] = [$defaults, false];
        }
        foreach ([self::ANY, $component] as $name) {
            foreach ($scoped[$name] ?? [] as $set) {
                if (\is_string($set)) {
                    foreach (preg_split('/\s+/', trim($set)) ?: [] as $variant) {
                        $found = '' === $variant ? null : self::variant($theme, $component, $variant);
                        if (null !== $found) {
                            $sets[] = $found;
                        } elseif ('' !== $variant) {
                            $warnings[] = [
                                \sprintf('defaults="%s: %s": the theme has no variant "%s" of <%s>', $name, $set, $variant, $component),
                                'Give it in variants: of the theme, or the props: :defaults="{'.$name.': {prop: value}}".',
                            ];
                        }
                    }
                } else {
                    $sets[] = [$set, self::ANY === $name];
                }
            }
        }
        foreach ($variants as $variant) {
            if ('' === $variant) {
                continue;
            }
            $found = self::variant($theme, $component, $variant);
            if (null === $found) {
                $names = self::variantNames($theme, $component);
                $warnings[] = [
                    \sprintf('<%s %s>: the theme has no such variant', $component, $variant),
                    [] !== $names ? \sprintf('The variants of <%s>: %s.', $component, implode(', ', $names)) : 'Give it in variants: of the theme.',
                ];
                continue;
            }
            $sets[] = $found;
        }

        $merged = [];
        foreach ($sets as [$set, $any]) {
            foreach ($set as $name => $value) {
                $name = self::internalName((string) $name);
                // A set of every component gives only the props this one has
                if ($any && null !== $known && !\in_array($name, $known, true) && !\in_array($name, ['class', 'style'], true)) {
                    continue;
                }
                $merged = self::merge($merged, $name, $value);
            }
        }

        // The classes of a box that are props, of the stylesheets and of Tailwind: under the props of the tag, over
        // the defaults and variants
        if ($box) {
            $class = trim(((string) ($merged['class'] ?? '')).' '.((string) ($tag['class'] ?? '')));
            [$fromTailwind, $rest] = self::fromClasses($theme, $class, $tailwind, $known, $sizes);
            // The classes of the stylesheets stay classes too: their other declarations are inlined
            $own = null !== $css ? $css->propsOf($class, $ancestors, 'Button' === $component ? 'a' : 'td', $theme) : [];
            foreach ([...$own, ...$fromTailwind] as $name => $value) {
                if (null !== $known && !\in_array($name, $known, true)) {
                    continue;
                }
                // A width or a height is a prop of the components with a size only (w-full of a Button is CSS)
                if (\in_array($name, CssClassProps::SIZE_PROPS, true) && !\in_array($name, $sizes, true)) {
                    continue;
                }
                if (\array_key_exists($name, $tag)) {
                    if (\is_scalar($tag[$name]) && self::sameValue($theme, $name, (string) $value, (string) $tag[$name])) {
                        continue;
                    }
                    $warnings[] = [
                        \sprintf('<%s %s="%s" class="...">: the prop and a class give it both, the prop wins', $component, self::templateName($name), \is_scalar($tag[$name]) ? (string) $tag[$name] : '...'),
                        'Keep one of them.',
                    ];
                    continue;
                }
                $merged[$name] = $value;
            }
            // mobile:px-4 alone: the top and the bottom stay the ones of the desktop
            if (\is_string($merged['mobilePadding'] ?? null) && str_contains($merged['mobilePadding'], 'x')) {
                $desktop = self::sides($theme, $tag['padding'] ?? $merged['padding'] ?? 0);
                $mobile = explode(' ', $merged['mobilePadding']);
                foreach ($mobile as $i => $side) {
                    $mobile[$i] = 'x' === $side ? $desktop[$i] : $side;
                }
                $merged['mobilePadding'] = implode(' ', $mobile);
            }
            unset($merged['class'], $tag['class']);
            if ('' !== $rest) {
                $merged['class'] = $rest;
            }
        }

        foreach ($tag as $name => $value) {
            $merged = self::merge($merged, $name, $value);
        }

        return ['props' => $merged, 'scoped' => $inner, 'warnings' => $warnings];
    }

    /**
     * The color a text component (Text, H1…H6, A) gets from its own classes, of the stylesheets and of
     * Tailwind: it keeps it inside a box with a color of its own, which it would take otherwise.
     *
     * @param list<string>                                          $ancestors
     * @param (\Closure(string): ?array{0: string, 1: string})|null $tailwind
     *
     * @return array{color?: string, darkColor?: string}
     */
    public static function classColor(Theme $theme, string $class, ?CssClassProps $css = null, array $ancestors = [], string $tag = 'p', ?\Closure $tailwind = null): array
    {
        if ('' === trim($class)) {
            return [];
        }
        $props = [...(null !== $css ? $css->propsOf($class, $ancestors, $tag, $theme) : []), ...self::fromClasses($theme, $class, $tailwind)[0]];

        return array_filter(['color' => $props['color'] ?? null, 'darkColor' => $props['darkColor'] ?? null], static fn (?string $value): bool => null !== $value);
    }

    /**
     * The props of a Row its classes give: gap: 8px 16px; width: 440px; text-align: center; vertical-align: middle; of
     * the CSS, gap-2, w-[440px], text-center, align-middle of Tailwind.
     *
     * @param list<string>                                          $ancestors
     * @param (\Closure(string): ?array{0: string, 1: string})|null $tailwind
     *
     * The classes of Tailwind that give only them are taken: not on the HTML, their CSS is the one of the row
     *
     * @return array{gap?: string, width?: string, align?: string, valign?: string, class?: string}
     */
    public static function rowProps(Theme $theme, string $class, ?CssClassProps $css = null, array $ancestors = [], ?\Closure $tailwind = null): array
    {
        [$fromTailwind, $rest] = self::fromClasses($theme, $class, $tailwind, ['gap', 'width', 'align', 'valign'], ['width']);
        $props = [...(null !== $css ? $css->propsOf($class, $ancestors, 'td', $theme) : []), ...$fromTailwind];
        $row = null !== $tailwind && trim($class) !== $rest ? ['class' => $rest] : [];
        foreach (['gap', 'width', 'align', 'valign'] as $name) {
            if (isset($props[$name]) && ('width' !== $name || !str_ends_with((string) $props[$name], '%'))) {
                $row[$name] = (string) $props[$name];
            }
        }

        return $row;
    }

    /**
     * The widths, the room on the left and the widths on phones of the columns of a Row by their classes, "class:w-1/2" of the template
     * (ComponentPreLexer): width and margin-left of the CSS of the class, of a rule of the rows around
     * (.cards .look-text) and of the name of the component (.kpis .Column { width: 25%; }); '' for a column the CSS
     * gives none. A width as it is stays.
     *
     * @param array<mixed>                                          $widths
     * @param list<string>                                          $ancestors the classes of the components around, the row last
     * @param (\Closure(string): ?array{0: string, 1: string})|null $tailwind
     *
     * @return array{widths: list<string>, offsets: list<string>, mobileWidths: list<string>}
     */
    public static function columnSizes(Theme $theme, array $widths, ?CssClassProps $css = null, array $ancestors = [], ?\Closure $tailwind = null): array
    {
        $component = null !== $css ? $css->propsOf('Column', $ancestors, 'td', $theme) : [];
        $found = ['widths' => [], 'offsets' => [], 'mobileWidths' => []];
        foreach ($widths as $width) {
            $width = \is_scalar($width) ? (string) $width : '';
            if (!str_starts_with($width, 'class:')) {
                $found['widths'][] = $width;
                $found['offsets'][] = '';
                $found['mobileWidths'][] = '';
                continue;
            }
            $class = substr($width, \strlen('class:'));
            $props = [...$component, ...('' === trim($class) ? [] : [...(null !== $css ? $css->propsOf($class, $ancestors, 'td', $theme) : []), ...self::fromClasses($theme, $class, $tailwind, null, ['width', 'marginLeft', 'mobileWidth'])[0]])];
            $found['widths'][] = (string) ($props['width'] ?? '');
            $found['offsets'][] = (string) ($props['marginLeft'] ?? '');
            $found['mobileWidths'][] = (string) ($props['mobileWidth'] ?? '');
        }

        return $found;
    }

    /**
     * The CSS of a class of the first CSS framework that has it, for $tailwind of resolve() and classColor().
     *
     * @param iterable<mixed> $providers the CSS providers: the frameworks among them
     *
     * @return (\Closure(string): ?array{0: string, 1: string})|null null without a framework
     */
    public static function frameworks(iterable $providers): ?\Closure
    {
        $frameworks = [];
        foreach ($providers as $provider) {
            if ($provider instanceof CssFrameworkInterface) {
                $frameworks[] = $provider;
            }
        }
        if ([] === $frameworks) {
            return null;
        }

        return static function (string $class) use ($frameworks): ?array {
            foreach ($frameworks as $framework) {
                $css = $framework->declarationsOf($class);
                if (null !== $css) {
                    return $css;
                }
            }

            return null;
        };
    }

    /**
     * mobile:padding → mobilePadding, dark:src → darkSrc; the others as they are.
     */
    public static function internalName(string $name): string
    {
        if (1 === preg_match('/^('.implode('|', self::PREFIXES).'):([a-zA-Z][\w-]*)$/', $name, $m)) {
            return $m[1].ucfirst($m[2]);
        }

        return $name;
    }

    /**
     * mobilePadding → mobile:padding: as the template writes it.
     */
    public static function templateName(string $name): string
    {
        if (1 === preg_match('/^('.implode('|', self::PREFIXES).')([A-Z]\w*)$/', $name, $m)) {
            return $m[1].':'.lcfirst($m[2]);
        }

        return $name;
    }

    /**
     * The variants a component can take: its own and the ones of every component.
     *
     * @return list<string>
     */
    public static function variantNames(Theme $theme, string $component): array
    {
        return array_values(array_unique(array_map('strval', [
            ...array_keys($theme->variants[$component] ?? []),
            ...array_keys($theme->variants[self::ANY] ?? []),
        ])));
    }

    /**
     * defaults="Button: big outline; Text: muted" or :defaults="{Button: 'big', Text: {color: 'muted'}}".
     *
     * @return array<string, list<string|array<string, mixed>>>
     */
    public static function parseDefaults(mixed $defaults): array
    {
        $parsed = [];
        if (\is_string($defaults)) {
            foreach (explode(';', $defaults) as $part) {
                if (1 === preg_match('/^\s*([A-Z*][\w:]*)\s*:\s*(.*?)\s*$/', $part, $m) && '' !== $m[2]) {
                    $parsed[$m[1]][] = $m[2];
                }
            }

            return $parsed;
        }
        foreach ((array) $defaults as $component => $set) {
            if (\is_string($set) || \is_array($set)) {
                $parsed[(string) $component][] = $set;
            }
        }

        return $parsed;
    }

    /**
     * The Tailwind classes of a box that are its props, and the other classes: by the CSS Tailwind makes of them
     * (CssFrameworkInterface::declarationsOf()), read as the rules of a stylesheet (CssClassProps::props()), so the.
     *
     * @theme of the theme, its @utility and the arbitrary values count: p-8, p-md, px-[5%], rounded-t-xl. A class
     * all of whose declarations are props the box has leaves the class list; the others stay, as CSS.
     *
     * @param (\Closure(string): ?array{0: string, 1: string})|null $tailwind
     * @param list<string>|null                                     $known    the props of the box
     * @param list<string>                                          $sizes    its width and height props (SizedComponent)
     *
     * @return array{0: array<string, string>, 1: string}
     */
    public static function fromClasses(Theme $theme, string $class, ?\Closure $tailwind, ?array $known = null, array $sizes = []): array
    {
        $items = preg_split('/\s+/', trim($class)) ?: [];
        if (null === $tailwind) {
            return [[], implode(' ', array_filter($items))];
        }
        $declarations = ['' => [], 'mobile' => [], 'dark' => []];
        $rest = [];
        $tokens = [];
        foreach ($items as $item) {
            if ('' === $item) {
                continue;
            }
            $css = $tailwind($item);
            $props = null !== $css ? CssClassProps::props($css[1], $css[0]) : [];
            if ([] === $props) {
                $rest[] = $item;
                continue;
            }
            $declarations[$css[0]][] = $css[1];
            // A class with other declarations (font-size of an @utility) or with a prop the box has not stays
            // width, height: props of the components with a size only
            $sizeProperties = implode('', array_map(static fn (string $prop): string => '|'.('marginLeft' === $prop ? 'margin-left' : $prop), array_intersect(['width', 'height', 'marginLeft'], $sizes)));
            $other = 1 === preg_match('/(?:^|;)\s*(?!(?:padding(?:-(?:top|right|bottom|left))?|background-color|color|border(?:-(?:width|style|color))?|border(?:-(?:top|bottom)-(?:left|right))?-radius|text-align|vertical-align|gap'.$sizeProperties.')\s*:)[a-z-]+\s*:/', $css[1]);
            $unknown = null !== $known && [] !== array_diff(array_keys(array_filter($props, static fn (string $prop): bool => !\in_array($prop, CssClassProps::SIZE_PROPS, true) || \in_array($prop, $sizes, true), \ARRAY_FILTER_USE_KEY)), $known);
            // A value the engine cannot read (bg-black/10, 2vw): the class does it, as CSS
            $unread = \in_array(null, $props, true);
            if ($other || $unknown || $unread) {
                $rest[] = $item;
            }
            // bg-soft: the token, which switches in the dark mode
            if (1 === preg_match('/^(?:(dark):)?(bg|text|border)-([\w-]+)$/', $item, $m) && isset($theme->colors[$m[3]])) {
                $tokens[('dark' === $m[1] ? 'dark' : '').$m[2]] = $m[3];
            }
        }

        $props = [];
        foreach ($declarations as $mode => $list) {
            if ([] !== $list) {
                $props = [...$props, ...array_filter(CssClassProps::props(implode('; ', $list), $mode), static fn (?string $value): bool => null !== $value)];
            }
        }

        // The colors as the tokens of the classes, and the short hex in full: #fff → #ffffff
        $token = static fn (?string $value, string $kind): ?string => null === $value ? null : (
            isset($tokens[$kind]) && self::sameColor($theme->color($tokens[$kind]), $value) ? $tokens[$kind] : self::longHex($value)
        );
        foreach (['background' => 'bg', 'darkBackground' => 'darkbg', 'color' => 'text', 'darkColor' => 'darktext', 'darkBorder' => 'darkborder'] as $name => $kind) {
            if (isset($props[$name])) {
                $props[$name] = (string) $token($props[$name], $kind);
            }
        }
        if (isset($props['border'])) {
            $parts = explode(' ', $props['border']);
            $parts[2] = (string) $token($parts[2] ?? 'border', 'border');
            $props['border'] = implode(' ', $parts);
        }
        // rounded-full
        if (isset($props['radius']) && 1 === preg_match('/^9999(?: 9999){0,3}$/', $props['radius'])) {
            $props['radius'] = 'full';
        }

        return [$props, implode(' ', $rest)];
    }

    private static function sameColor(string $a, string $b): bool
    {
        return strtolower(self::longHex($a)) === strtolower(self::longHex($b));
    }

    /**
     * #abc → #aabbcc; the others as they are.
     */
    private static function longHex(string $color): string
    {
        return 1 === preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/i', $color, $m) ? strtolower('#'.$m[1].$m[1].$m[2].$m[2].$m[3].$m[3]) : $color;
    }

    /**
     * The value of a class and of a prop are the same: p-8 is padding="32", as "32px" and "xl" of the spacing.
     */
    private static function sameValue(Theme $theme, string $name, string $fromClass, string $ofTag): bool
    {
        if (!\in_array($name, ['padding', 'mobilePadding', 'radius'], true)) {
            return $fromClass === $ofTag;
        }
        $sides = static function (string $value) use ($theme): array {
            $parts = array_map(static fn (string $part): string => preg_replace('/px$/', '', $part) ?? $part, preg_split('/\s+/', trim($theme->space($value))) ?: []);

            return [$parts[0] ?? '', $parts[1] ?? $parts[0] ?? '', $parts[2] ?? $parts[0] ?? '', $parts[3] ?? $parts[1] ?? $parts[0] ?? ''];
        };

        return $sides($fromClass) === $sides($ofTag);
    }

    /**
     * padding="16 24", "md" → the four sides, px, as CSS reads one to four values.
     *
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    private static function sides(Theme $theme, mixed $padding): array
    {
        $values = preg_split('/\s+/', trim(Sizes::toPx($theme->space($padding)))) ?: ['0'];

        return match (\count($values)) {
            1 => [$values[0], $values[0], $values[0], $values[0]],
            2 => [$values[0], $values[1], $values[0], $values[1]],
            3 => [$values[0], $values[1], $values[2], $values[1]],
            default => [$values[0], $values[1], $values[2], $values[3]],
        };
    }

    /**
     * Whether the theme has the variant of the component, or of every component.
     */
    public static function hasVariant(Theme $theme, string $component, string $name): bool
    {
        return null !== self::variant($theme, $component, $name);
    }

    /**
     * A variant of the component, or of every component: [props, of every component].
     *
     * @return array{0: array<string, mixed>, 1: bool}|null
     */
    private static function variant(Theme $theme, string $component, string $name): ?array
    {
        if (isset($theme->variants[$component][$name])) {
            return [$theme->variants[$component][$name], false];
        }
        if (isset($theme->variants[self::ANY][$name])) {
            return [$theme->variants[self::ANY][$name], true];
        }

        return null;
    }

    /**
     * @param array<string, mixed> $props
     *
     * @return array<string, mixed>
     */
    private static function merge(array $props, string $name, mixed $value): array
    {
        $props[$name] = \in_array($name, ['class', 'style'], true) && isset($props[$name])
            && \is_scalar($props[$name]) && \is_scalar($value)
            ? trim($props[$name].' '.$value)
            : $value;

        return $props;
    }
}
