<?php

namespace Typefoundry\Letterpress\Css;

use Typefoundry\Letterpress\Component\BuiltinComponents;
use Typefoundry\Letterpress\Component\PropsMounter;
use Typefoundry\Letterpress\Infrastructure\Css\FileCssProvider;
use Typefoundry\Letterpress\Theme\Theme;

/**
 * The rules of the stylesheets of the application that are box props: .step-card { padding: 12px 16px;
 * background-color: #eef2ff; border-radius: 12px; } on a box is padding="12 16" background="#eef2ff" radius="12",
 * so the engine counts the padding in the widths of the columns, gives Outlook its bgcolor, makes the dark and
 * the phone versions. The class stays on the box: its other declarations (fonts, line-height) are inlined as before.
 *
 * The selectors read are made of classes, with a tag or not: .card, .note, .tip, td.card, .list .card, .list > .card,
 * body .card. The ancestors are the components around (their classes); > is read as a descendant, as a box is in
 * tables in the HTML (FileCssProvider writes it so for the inliner too). The rules apply as CSS does: by specificity,
 * then in their order. At the top, in @media (max-width: ...) → the mobile: props, in
 *
 * @media (prefers-color-scheme: dark) → the dark: props. The declarations:
 * - padding, padding-top/right/bottom/left → padding, mobile:padding;
 * - background-color, background of a color alone → background, dark:background;
 * - color → color, dark:color;
 * - border, border-width, border-style, border-color → border, dark:border (its color);
 * - border-radius (one to four corners), border-top-left-radius... → radius;
 * - text-align → align, mobile:align; vertical-align → valign;
 * - width, height → width, mobile:width, height, mobile:height of the components with a size; margin-left of a
 *   <Column> → the room on its left in its row, on the desktop.
 * The lengths: px, rem (16px), em (the font-size of the rule, 16px), % of a padding (of the box around, at the render),
 * calc() of them. A declaration of these that cannot be read (vw, a background image, % on phones) is left to the
 * inliner, and the props of the rules under it are dropped for it, so that the CSS wins as it would.
 * Pseudo-classes (:hover), attributes, ids, + and ~ are left to the inliner as any CSS.
 */
final class CssClassProps
{
    /** The props of a width or a height: of the components with a size only (SizedComponent) */
    public const SIZE_PROPS = ['width', 'mobileWidth', 'height', 'mobileHeight', 'marginLeft'];

    /**
     * The components a rule of whose name is their look, and the element their class goes on: the one that gets the
     * declarations of the rule that are no props (nameRules()). A Row gives its class to each of its columns, under
     * the look of the columns.
     */
    private const NAMED = [
        'Row' => 'column-cell', 'Body' => 'body-cell', 'Container' => 'container-cell', 'Section' => 'section-cell',
        'Background' => 'background-cell', 'Column' => 'column-cell', 'Button' => 'button',
    ];

    /** The tags that are around every box in the HTML: body .card, table .card */
    private const FRAME_TAGS = ['html', 'body', 'table', 'tbody', 'tr', 'td', 'center'];

    /**
     * @var list<array{mode: string, chain: list<array{tag: ?string, classes: list<string>}>, specificity: int, order: int, props: array<string, ?string>}>|null
     */
    private ?array $rules = null;

    private string $version = '';

    /** The stylesheets of the e-mail being built, after the ones of the files */
    private ?Stylesheets $stylesheets = null;

    /**
     * @param list<string> $paths the stylesheets: files and directories (FileCssProvider::files())
     */
    public function __construct(
        private readonly array $paths = [],
    ) {
    }

    /**
     * The stylesheets the e-mail adds for itself (<Style href="...">): their rules after the ones of the files.
     */
    public function setStylesheets(?Stylesheets $stylesheets): void
    {
        $this->stylesheets = $stylesheets;
    }

    /**
     * Of the stylesheets of the application among CSS providers: the FileCssProvider but the one of the built-in
     * components.
     *
     * @param iterable<CssProviderInterface> $providers
     */
    public static function ofProviders(iterable $providers): self
    {
        $paths = [];
        foreach ($providers as $provider) {
            if ($provider instanceof FileCssProvider) {
                foreach ($provider->paths() as $path) {
                    if ($path !== BuiltinComponents::stylesheet()) {
                        $paths[] = $path;
                    }
                }
            }
        }

        return new self($paths);
    }

    /**
     * The props of an element with these classes inside the components with those: the rules that match, by
     * specificity, then in their order. A prop a rule cannot give (vw, an image) is not given: the CSS does it.
     *
     * @param list<string> $ancestors the classes of the components around, the closest last
     * @param string       $tag       of the element the class goes on: td for a box, a for a Button
     *
     * @return array<string, string>
     */
    public function propsOf(string $class, array $ancestors = [], string $tag = 'td', ?Theme $theme = null): array
    {
        $rules = $this->rules($theme);
        if ([] === $rules) {
            return [];
        }
        $classes = self::classList($class);
        if ([] === $classes) {
            return [];
        }
        $lists = array_map(self::classList(...), $ancestors);

        $matching = array_values(array_filter($rules, static fn (array $rule): bool => self::matches($rule['chain'], $classes, $tag, $lists)));
        usort($matching, static fn (array $a, array $b): int => [$a['specificity'], $a['order']] <=> [$b['specificity'], $b['order']]);

        $props = [];
        foreach ($matching as $rule) {
            foreach ($rule['props'] as $name => $value) {
                if (null === $value) {
                    unset($props[$name]);
                } else {
                    $props[$name] = $value;
                }
            }
        }

        return $props;
    }

    /**
     * @return list<array{mode: string, chain: list<array{tag: ?string, classes: list<string>}>, specificity: int, order: int, props: array<string, ?string>}>
     */
    public function rules(?Theme $theme = null): array
    {
        $files = FileCssProvider::files($this->paths);
        // A stylesheet changed: read again (the preview and the tests change them while the process runs)
        $version = implode('|', array_map(static fn (string $file): string => $file.':'.(is_file($file) ? (string) filemtime($file) : ''), $files))
            .'|'.($this->stylesheets?->version() ?? '')
            .'|'.(null !== $theme ? hash('xxh128', serialize([$theme->colors, $theme->variables()])) : '');
        if (null !== $this->rules && $version === $this->version) {
            return $this->rules;
        }
        $this->version = $version;
        $css = '';
        foreach ($files as $file) {
            $css .= (is_file($file) ? (string) file_get_contents($file) : '')."\n";
        }
        $css .= $this->stylesheets?->css() ?? '';
        // var(--color-surface) is the token surface, which switches in the dark mode; var(--spacing-md) 16px
        if (null !== $theme) {
            $css = $theme->resolveVariables($css, true);
        }

        return $this->rules = self::parse($css);
    }

    /**
     * @return list<array{mode: string, chain: list<array{tag: ?string, classes: list<string>}>, specificity: int, order: int, props: array<string, ?string>}>
     */
    public static function parse(string $css): array
    {
        $rules = [];
        foreach (CssParser::blocks($css) as [$prelude, $body]) {
            if (str_starts_with($prelude, '@media')) {
                $mode = self::mediaMode($prelude);
                if (null === $mode) {
                    continue;
                }
                foreach (CssParser::blocks($body) as [$selector, $declarations]) {
                    self::add($rules, $selector, $declarations, $mode);
                }
            } elseif (!str_starts_with($prelude, '@')) {
                self::add($rules, $prelude, $body, '');
            }
        }

        return $rules;
    }

    /**
     * The stylesheets of the application as the inliner takes them: .a > .b as .a .b, and what the rules of the names of
     * the components (.Button, .Section) say besides their props.
     */
    public static function forInliner(string $css): string
    {
        $css = self::childToDescendant($css);
        $rules = '';
        foreach (array_keys(self::NAMED) as $component) {
            $rules .= self::nameRules($css, $component);
        }

        return $rules.$css;
    }

    /**
     * .Button { padding: 14px; font-size: 17px; } → .lp-button { font-size: 17px; }, .Section → .lp-section-cell: no tag
     * has the class Button, and what is not a prop of the component (a font, letter-spacing, a shadow, :hover) was in no
     * e-mail. As a class of the tag gives it. Before the other rules: a class of the tag wins over the look of all.
     *
     * @param key-of<self::NAMED>        $component
     * @param ''|'mobile'|'dark'|'other' $mode
     */
    private static function nameRules(string $css, string $component, string $mode = ''): string
    {
        if (!str_contains($css, '.'.$component)) {
            return '';
        }
        $result = '';
        foreach (CssParser::blocks($css) as [$prelude, $body]) {
            if (str_starts_with($prelude, '@media')) {
                $rules = self::nameRules($body, $component, self::mediaMode($prelude) ?? 'other');
                $result .= '' !== $rules ? $prelude." {\n".$rules."}\n" : '';
                continue;
            }
            if (str_starts_with($prelude, '@')) {
                continue;
            }
            foreach (CssParser::selectors($prelude) as $selector) {
                $selector = trim($selector);
                // Of the element itself: the boxes around are read by their classes
                $target = (string) preg_replace('/\.'.$component.'(?![\w-])(?=[^\s>+~]*$)/', '.'.CssClass::of(self::NAMED[$component]), $selector, 1, $count);
                if (0 === $count) {
                    continue;
                }
                // The props are read of .Button, .hero .Button, not of .Button:hover, .Button.big
                $chain = 'other' !== $mode ? self::chain($selector) : null;
                $read = null !== $chain && 1 === \count($chain[\count($chain) - 1]['classes']);
                $declarations = self::besidesProps($body, $component, 'other' === $mode ? '' : $mode, $read);
                $result .= '' !== $declarations ? $target.' { '.$declarations." }\n" : '';
            }
        }

        return $result;
    }

    /**
     * The declarations of a rule of the name of a component without the ones that are its props.
     *
     * @param key-of<self::NAMED> $component
     * @param ''|'mobile'|'dark'  $mode
     * @param bool                $read      whether the props of this rule are read
     */
    private static function besidesProps(string $body, string $component, string $mode, bool $read): string
    {
        $class = BuiltinComponents::classes()[$component];
        $sizes = BuiltinComponents::sizeProps($class);
        $known = array_filter(
            array_keys(PropsMounter::propsOf($class)),
            static fn (string $prop): bool => !\in_array($prop, self::SIZE_PROPS, true) || \in_array($prop, $sizes, true),
        );
        $kept = [];
        // Not a ; of url(data:image/png;base64,...) or of a string
        foreach (preg_split('/;(?![^(]*\))(?=(?:[^"]*"[^"]*")*[^"]*$)/', $body) ?: [] as $declaration) {
            $declaration = trim($declaration);
            // The size and the gaps of a row are not the ones of each of its columns
            if ('' === $declaration || ('Row' === $component && 1 === preg_match('/^(?:(?:min-|max-)?(?:width|height)|margin(?:-\w+)?|(?:row-|column-)?gap)\s*:/i', $declaration))) {
                continue;
            }
            $props = $read ? self::props($declaration, $mode) : [];
            // null: a value the engine cannot read is left to the CSS
            if ([] === $props || \in_array(null, $props, true) || [] !== array_diff(array_keys($props), $known)) {
                $kept[] = $declaration.';';
            }
        }

        return implode(' ', $kept);
    }

    /**
     * @return 'mobile'|'dark'|null
     */
    private static function mediaMode(string $prelude): ?string
    {
        return match (true) {
            1 === preg_match('/prefers-color-scheme\s*:\s*dark/i', $prelude) => 'dark',
            1 === preg_match('/max-width/i', $prelude) => 'mobile',
            default => null,
        };
    }

    /**
     * .a > .b → .a .b, for the inliner: a box is in tables in the HTML, its children are never its children there.
     */
    public static function childToDescendant(string $css): string
    {
        return (string) preg_replace('/(\.[\w-]+)\s*>\s*(?=[a-z]*\.[\w-])/i', '$1 ', $css);
    }

    /**
     * @param list<array{tag: ?string, classes: list<string>}> $chain
     * @param list<string>                                     $classes
     * @param list<list<string>>                               $ancestors
     */
    private static function matches(array $chain, array $classes, string $tag, array $ancestors): bool
    {
        $target = $chain[\count($chain) - 1];
        if ((null !== $target['tag'] && $target['tag'] !== $tag) || [] !== array_diff($target['classes'], $classes)) {
            return false;
        }
        // The ancestors from the closest one: each part of the selector before matches one of them, in order
        $index = \count($ancestors) - 1;
        for ($part = \count($chain) - 2; $part >= 0; --$part) {
            $compound = $chain[$part];
            if ([] === $compound['classes']) {
                if (!\in_array($compound['tag'], self::FRAME_TAGS, true)) {
                    return false;
                }
                continue;
            }
            while ($index >= 0 && [] !== array_diff($compound['classes'], $ancestors[$index])) {
                --$index;
            }
            if ($index < 0) {
                return false;
            }
            --$index;
        }

        return true;
    }

    /**
     * @param list<array{mode: string, chain: list<array{tag: ?string, classes: list<string>}>, specificity: int, order: int, props: array<string, ?string>}> $rules
     * @param ''|'mobile'|'dark'                                                                                                                              $mode
     */
    private static function add(array &$rules, string $selectors, string $declarations, string $mode): void
    {
        $props = null;
        foreach (CssParser::selectors($selectors) as $selector) {
            $chain = self::chain(trim($selector));
            if (null === $chain) {
                continue;
            }
            $props ??= self::props($declarations, $mode);
            if ([] === $props) {
                return;
            }
            $specificity = 0;
            foreach ($chain as $compound) {
                $specificity += 10 * \count($compound['classes']) + (null !== $compound['tag'] ? 1 : 0);
            }
            $rules[] = ['mode' => $mode, 'chain' => $chain, 'specificity' => $specificity, 'order' => \count($rules), 'props' => $props];
        }
    }

    /**
     * ".list > td.card" → [{tag: null, classes: [list]}, {tag: td, classes: [card]}]; null for the selectors that are
     * not read: no class on the element, pseudo-classes, attributes, ids, + and ~.
     *
     * @return list<array{tag: ?string, classes: list<string>}>|null
     */
    private static function chain(string $selector): ?array
    {
        $parts = preg_split('/\s*>\s*|\s+/', $selector) ?: [];
        $chain = [];
        foreach ($parts as $part) {
            if (1 !== preg_match('/^([a-z][a-z0-9]*)?((?:\.-?[_a-zA-Z][\w-]*)*)$/', $part, $m) || ('' === $m[1] && '' === $m[2])) {
                return null;
            }
            $chain[] = [
                'tag' => '' !== $m[1] ? strtolower($m[1]) : null,
                'classes' => array_values(array_filter(explode('.', $m[2]))),
            ];
        }
        if ([] === $chain || [] === $chain[\count($chain) - 1]['classes']) {
            return null;
        }

        return $chain;
    }

    /**
     * The box props of declarations: "padding-left: 24px; border-radius: 12px" → padding, radius. On phones, a side
     * of the padding the declarations do not give is "x": the one of the desktop, as in CSS (PropsResolver fills it).
     *
     * @param ''|'mobile'|'dark' $mode
     *
     * @return array<string, ?string> a null prop: the rule gives it in a way the engine cannot read
     */
    public static function props(string $declarations, string $mode): array
    {
        $values = [];
        foreach (explode(';', $declarations) as $declaration) {
            if (1 === preg_match('/^\s*([a-z-]+)\s*:\s*(.+?)\s*(?:!important)?\s*$/is', $declaration, $m)) {
                $values[strtolower($m[1])] = trim($m[2]);
            }
        }
        $fontSize = isset($values['font-size']) ? self::length($values['font-size'], 16) : null;
        $em = null !== $fontSize && !str_ends_with($fontSize, '%') ? (int) $fontSize : 16;

        $props = [];

        // The padding: % of a phone screen is not known, it stays CSS there
        $sides = null;
        $unread = false;
        if (isset($values['padding'])) {
            $sides = self::sides($values['padding'], $em);
            $unread = null === $sides;
        }
        foreach (['padding-top' => 0, 'padding-right' => 1, 'padding-bottom' => 2, 'padding-left' => 3] as $name => $side) {
            if (isset($values[$name])) {
                $length = self::length($values[$name], $em);
                if (null === $length) {
                    $unread = true;
                    continue;
                }
                $sides ??= 'mobile' === $mode ? ['x', 'x', 'x', 'x'] : ['0', '0', '0', '0'];
                $sides[$side] = $length;
            }
        }
        if ('dark' !== $mode && (null !== $sides || $unread)) {
            $mobilePercent = 'mobile' === $mode && null !== $sides && [] !== array_filter($sides, static fn (string $side): bool => str_ends_with($side, '%'));
            $props['mobile' === $mode ? 'mobilePadding' : 'padding'] = $unread || $mobilePercent ? null : implode(' ', $sides);
        }

        if ('mobile' !== $mode && (isset($values['background-color']) || isset($values['background']))) {
            $background = $values['background-color'] ?? $values['background'];
            $props['dark' === $mode ? 'darkBackground' : 'background'] = self::color($background);
        }
        if ('mobile' !== $mode && isset($values['color'])) {
            $props['dark' === $mode ? 'darkColor' : 'color'] = self::color($values['color']);
        }

        $border = self::border($values, $em);
        if (false === $border && 'mobile' !== $mode) {
            $props['dark' === $mode ? 'darkBorder' : 'border'] = null;
        } elseif (\is_array($border) && 'mobile' !== $mode) {
            if ('dark' === $mode) {
                if (null !== $border['color']) {
                    $props['darkBorder'] = $border['color'];
                }
            } else {
                // border-0, border-none: no border
                $props['border'] = 'none' === $border['style'] || '0' === $border['width'] ? '0' : trim(($border['width'] ?? '1').' '.($border['style'] ?? 'solid').' '.($border['color'] ?? 'border'));
            }
        }

        if ('' === $mode) {
            $radius = self::radius($values, $em);
            if (false !== $radius) {
                $props['radius'] = $radius;
            }
        }
        if ('dark' !== $mode && isset($values['text-align'])) {
            $props['mobile' === $mode ? 'mobileAlign' : 'align'] = \in_array($values['text-align'], ['left', 'center', 'right'], true) ? $values['text-align'] : null;
        }
        if ('' === $mode && isset($values['vertical-align'])) {
            $props['valign'] = \in_array($values['vertical-align'], ['top', 'middle', 'bottom'], true) ? $values['vertical-align'] : null;
        }
        // h-6, w-1/3: px or %; what is not read (vw, auto, fit-content) stays CSS, without a prop
        foreach (['width' => ['width', 'mobileWidth'], 'height' => ['height', 'mobileHeight']] as $property => [$prop, $mobileProp]) {
            $length = 'dark' !== $mode && isset($values[$property]) ? self::length($values[$property], $em) : null;
            // mobile:w-auto: a column keeps on phones the share of the row it has on the desktop
            if ('mobile' === $mode && 'width' === $property && 'auto' === trim($values[$property] ?? '')) {
                $length = 'auto';
            }
            if (null !== $length && ('width' === $property || !str_ends_with($length, '%'))) {
                $props['mobile' === $mode ? $mobileProp : $prop] = $length;
            }
        }

        // margin-left of a column: room on its left in its row (ml-[8.333%]), on the desktop only
        if ('' === $mode && isset($values['margin-left'])) {
            $length = self::length($values['margin-left'], $em);
            if (null !== $length) {
                $props['marginLeft'] = $length;
            }
        }

        // gap: 10px 20px, as the prop gap="10 20": between the lines (the components of a box), between the columns
        if ('dark' !== $mode && isset($values['gap'])) {
            $gaps = array_map(static fn (string $value): ?string => self::length($value, $em), preg_split('/\s+/', trim($values['gap'])) ?: []);
            if (\in_array(\count($gaps), [1, 2], true) && [] === array_filter($gaps, static fn (?string $gap): bool => null === $gap || str_ends_with($gap, '%'))) {
                $props['mobile' === $mode ? 'mobileGap' : 'gap'] = implode(' ', array_unique($gaps));
            }
        }

        return $props;
    }

    /**
     * border-radius, border-top-left-radius...: "16 16 0 0"; false when the rule gives none; null when it is
     * not read (two radii of a corner: 10px / 20px, vw).
     *
     * @param array<string, string> $values
     */
    private static function radius(array $values, int $em): string|false|null
    {
        $corners = null;
        if (isset($values['border-radius'])) {
            if (str_contains($values['border-radius'], '/')) {
                return null;
            }
            $corners = self::sides($values['border-radius'], $em);
            if (null === $corners) {
                return null;
            }
        }
        foreach (['border-top-left-radius' => 0, 'border-top-right-radius' => 1, 'border-bottom-right-radius' => 2, 'border-bottom-left-radius' => 3] as $name => $corner) {
            if (isset($values[$name])) {
                $length = self::length($values[$name], $em);
                if (null === $length) {
                    return null;
                }
                $corners ??= ['0', '0', '0', '0'];
                $corners[$corner] = $length;
            }
        }
        if (null === $corners) {
            return false;
        }

        return 1 === \count(array_unique($corners)) ? $corners[0] : implode(' ', $corners);
    }

    /**
     * @param array<string, string> $values
     *
     * @return array{width: ?string, style: ?string, color: ?string}|false|null false: not read; null: no border
     */
    private static function border(array $values, int $em): array|false|null
    {
        $border = ['width' => null, 'style' => null, 'color' => null];
        if (isset($values['border'])) {
            if (\in_array(strtolower($values['border']), ['0', 'none'], true)) {
                return ['width' => '0', 'style' => 'none', 'color' => null];
            }
            foreach (preg_split('/\s+(?![^(]*\))/', $values['border']) ?: [] as $part) {
                if (\in_array($part, ['solid', 'dashed', 'dotted', 'double'], true)) {
                    $border['style'] = $part;
                } elseif (null !== ($length = self::length($part, $em)) && !str_ends_with($length, '%')) {
                    $border['width'] = $length;
                } elseif (null !== self::color($part)) {
                    $border['color'] = self::color($part);
                } else {
                    return false;
                }
            }
        }
        if (isset($values['border-width'])) {
            $length = self::length($values['border-width'], $em);
            if (null === $length || str_ends_with($length, '%')) {
                return false;
            }
            $border['width'] = $length;
        }
        if (isset($values['border-style'])) {
            $border['style'] = $values['border-style'];
        }
        if (isset($values['border-color'])) {
            $border['color'] = self::color($values['border-color']);
            if (null === $border['color']) {
                return false;
            }
        }

        return [null, null, null] === array_values($border) ? null : $border;
    }

    /**
     * "12px 1rem" → the four sides as CSS reads one to four values; null when one is not read.
     *
     * @return array{0: string, 1: string, 2: string, 3: string}|null
     */
    private static function sides(string $value, int $em): ?array
    {
        $values = [];
        foreach (preg_split('/\s+(?![^(]*\))/', trim($value)) ?: [] as $part) {
            $length = self::length($part, $em);
            if (null === $length) {
                return null;
            }
            $values[] = $length;
        }

        return match (\count($values)) {
            1 => [$values[0], $values[0], $values[0], $values[0]],
            2 => [$values[0], $values[1], $values[0], $values[1]],
            3 => [$values[0], $values[1], $values[2], $values[1]],
            4 => [$values[0], $values[1], $values[2], $values[3]],
            default => null,
        };
    }

    /**
     * A length → px as a string, or "5%" as it is; rem of 16px, em of the font size; calc() of px, rem and em.
     * null when it is not one: vw, auto, calc() with %.
     */
    private static function length(string $value, int $em): ?string
    {
        $value = trim($value);
        if (1 === preg_match('/^(\d*\.?\d+)%$/', $value)) {
            return $value;
        }
        if (1 === preg_match('/^calc\((.+)\)$/i', $value, $m)) {
            // % of what is not known here, vw, var(): left to the CSS
            if (1 === preg_match('/[a-z%]/i', (string) preg_replace('/(\d*\.?\d+)(?:px|rem|em)\b/i', '$1', $m[1]))) {
                return null;
            }
            $expression = preg_replace_callback(
                '/(\d*\.?\d+)(px|rem|em)?/',
                static fn (array $n): string => (string) ((float) $n[1] * match ($n[2] ?? '') {
                    'rem' => 16, 'em' => $em, default => 1,
                }),
                $m[1],
            );
            $result = null !== $expression ? self::evaluate($expression) : null;

            return null === $result ? null : (string) (int) round($result);
        }
        // 3.40282e38px: rounded-full of Tailwind
        if (1 !== preg_match('/^(\d*\.?\d+(?:e[+-]?\d+)?)(px|rem|em)?$/i', $value, $m)) {
            return null;
        }

        return (string) (int) min(9999, round((float) $m[1] * match (strtolower($m[2] ?? '')) {
            'rem' => 16, 'em' => $em, default => 1,
        }));
    }

    /**
     * The arithmetic of calc() once its lengths are numbers: + - * / and parentheses; null for anything else.
     */
    private static function evaluate(string $expression): ?float
    {
        preg_match_all('/\d*\.?\d+|[-+*\/()]|\S/', $expression, $matches);
        $tokens = $matches[0];
        foreach ($tokens as $token) {
            if (1 !== preg_match('/^(?:\d*\.?\d+|[-+*\/()])$/', $token)) {
                return null;
            }
        }
        $position = 0;
        $parse = static function (int $level) use (&$parse, $tokens, &$position): ?float {
            if (2 === $level) {
                $token = $tokens[$position++] ?? null;
                if ('(' === $token) {
                    $value = $parse(0);

                    // The expression may end before its closing parenthesis
                    return ')' === ($tokens[$position++] ?? null) ? $value : null;
                }
                if ('-' === $token) {
                    $value = $parse(2);

                    return null === $value ? null : -$value;
                }

                return null !== $token && is_numeric($token) ? (float) $token : null;
            }
            $value = $parse($level + 1);
            while (null !== $value && \in_array($tokens[$position] ?? null, 0 === $level ? ['+', '-'] : ['*', '/'], true)) {
                $operator = $tokens[$position++];
                $right = $parse($level + 1);
                if (null === $right || ('/' === $operator && 0.0 === $right)) {
                    return null;
                }
                $value = match ($operator) {
                    '+' => $value + $right, '-' => $value - $right, '*' => $value * $right, default => $value / $right,
                };
            }

            return $value;
        };
        $result = $parse(0);

        return $position === \count($tokens) ? $result : null;
    }

    /**
     * A color for a prop: hex, a name, rgb() as hex (bgcolor of Outlook takes no rgb()); null when it is not one or
     * is see-through (rgba with an alpha, transparent): left to the CSS.
     */
    private static function color(string $value): ?string
    {
        $value = trim($value);
        if (1 === preg_match('/^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)\s*(?:[,\/]\s*([\d.]+%?)\s*)?\)$/i', $value, $m)) {
            if (isset($m[4]) && !\in_array($m[4], ['1', '1.0', '100%'], true)) {
                return null;
            }

            return \sprintf('#%02x%02x%02x', min(255, (int) $m[1]), min(255, (int) $m[2]), min(255, (int) $m[3]));
        }
        if (1 === preg_match('/^(?:#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?|[a-z][a-z0-9-]*)$/', $value)
            && !\in_array(strtolower($value), ['none', 'inherit', 'initial', 'unset', 'currentcolor', 'transparent'], true)) {
            return $value;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function classList(string $class): array
    {
        return array_values(array_filter(preg_split('/\s+/', trim($class)) ?: [], static fn (string $name): bool => '' !== $name));
    }
}
