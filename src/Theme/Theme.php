<?php

namespace Typefoundry\Letterpress\Theme;

use Typefoundry\Letterpress\Css\CssClass;

/**
 * The design tokens of the e-mails, given once and used everywhere:
 * - the styles of the built-in components (ThemeCssProvider): fonts, colors of the text, links, dividers,
 *   the sizes of the headings;
 * - the defaults of their props: <Button> is "primary", props take token names: background="success",
 *   padding="md" (the spacing scale);
 * - the defaults of the props (components) and the variants, named sets of props (variants), of a component
 *   or of every one ('*'): <Button outline>, <Section card>;
 * - the dark mode (darkColors): the colors of the tokens when the mail client is dark;
 * - the web fonts (fonts): <Head> puts them in;
 * - Tailwind: tailwindTheme() is its @theme, so bg-primary, font-heading or p-md are the same colors, fonts, sizes;
 * - the "mobile" breakpoint: the mobile: props (<Column mobile:width>), <MobileOnly>, the mobile: variant of Tailwind;
 *
 * In the templates it is the "email_theme" variable: {{ email_theme.color('primary') }}.
 * Colors are hex: mail clients do not support oklch() or CSS variables.
 */
final readonly class Theme
{
    public const DEFAULT_COLORS = [
        'primary' => '#4f46e5',
        'on-primary' => '#ffffff',
        'secondary' => '#18181b',
        'on-secondary' => '#ffffff',
        // AA contrast on white and on the background (4.5:1): the text of these colors stays readable
        'success' => '#15803d',
        'warning' => '#b45309',
        'danger' => '#dc2626',
        'text' => '#3f3f46',
        'heading' => '#18181b',
        'muted' => '#666670',
        'link' => '#4f46e5',
        'background' => '#f4f4f5',
        'surface' => '#ffffff',
        'border' => '#e4e4e7',
    ];

    /** level → size, line height (px), weight; mobileSize and mobileLineHeight for phones */
    public const DEFAULT_HEADINGS = [
        1 => ['size' => 28, 'lineHeight' => 36, 'weight' => 'bold'],
        2 => ['size' => 22, 'lineHeight' => 30, 'weight' => 'bold'],
        3 => ['size' => 18, 'lineHeight' => 26, 'weight' => 'bold'],
        4 => ['size' => 16, 'lineHeight' => 24, 'weight' => 'bold'],
        5 => ['size' => 14, 'lineHeight' => 20, 'weight' => 'bold'],
        6 => ['size' => 12, 'lineHeight' => 18, 'weight' => 'bold'],
    ];

    /**
     * The sizes of the text besides the base one: <Text size="sm">, --text-sm of the theme. Any other name of the
     * theme is one more: --text-eyebrow: 11px; --text-eyebrow--letter-spacing: 0.08em.
     */
    public const DEFAULT_TEXT_SIZES = [
        'xs' => ['size' => 12, 'lineHeight' => 16],
        'sm' => ['size' => 14, 'lineHeight' => 20],
        'lg' => ['size' => 18, 'lineHeight' => 28],
        'xl' => ['size' => 20, 'lineHeight' => 28],
    ];

    /** The sizes of the containers of Tailwind (max-w-sm: 24rem): the names of the spacing must not change them */
    private const TAILWIND_CONTAINERS = ['3xs', '2xs', 'xs', 'sm', 'md', 'lg', 'xl', '2xl', '3xl', '4xl', '5xl', '6xl', '7xl'];

    /** name → px: padding="md", padding="sm lg", <Section height="xl" />, p-md of Tailwind */
    public const DEFAULT_SPACING = [
        'none' => 0,
        'xs' => 4,
        'sm' => 8,
        'md' => 16,
        'lg' => 24,
        'xl' => 32,
        '2xl' => 48,
        '3xl' => 64,
    ];

    /** @var array<string, string> token → color */
    public array $colors;

    /** @var array<string, string> token → color in the dark mode; empty: no dark mode */
    public array $darkColors;

    /** @var array<int, array{size: int, lineHeight: int, weight: int|string, mobileSize?: int, mobileLineHeight?: int}> */
    public array $headings;

    /** @var array<string, array<string, int|string>> name → size, lineHeight, weight, letterSpacing, transform, mobileSize, mobileLineHeight */
    public array $textSizes;

    /** @var array<string, int> */
    public array $spacing;

    /** @var list<array{family: string, url: string, weight: int|string, style: string, format: string}> */
    public array $fonts;

    public const COLOR_SCHEME_LIGHT_DARK = 'light dark';

    public const COLOR_SCHEME_LIGHT_ONLY = 'light only';

    /**
     * @param array<string, string>                              $colors     merged with DEFAULT_COLORS
     * @param array<string, string>                              $darkColors the colors of the tokens in the dark mode of mail clients:
     *                                                                       ['background' => '#18181b', 'surface' => '#27272a', 'text' => '#e4e4e7'];
     *                                                                       a token without one keeps its color
     * @param array<int|string, array<string, int|string>>       $headings   merged with DEFAULT_HEADINGS by level:
     *                                                                       [1 => ['size' => 32, 'mobileSize' => 26]]
     * @param array<string, int>                                 $spacing    merged with DEFAULT_SPACING
     * @param list<array<string, int|string>>                    $fonts      web fonts: [['family' => 'Inter', 'url' => 'https://.../inter.woff2',
     *                                                                       'weight' => 400]]; put the family into fontFamily too
     * @param array<string, array<string, mixed>>                $components the defaults of the props of the components:
     *                                                                       ['Button' => ['radius' => 999], 'Container' => ['padding' => 32]]
     * @param array<string, array<string, array<string, mixed>>> $variants   named sets of props:
     *                                                                       ['Button' => ['outline' => ['background' => 'surface', 'color' => 'primary']]]
     *                                                                       → <Button outline>; '*': of every component
     * @param array<string, array<string, int|string>>           $textSizes  the sizes of the text, merged with
     *                                                                       DEFAULT_TEXT_SIZES by name: ['eyebrow' => ['size' => 11,
     *                                                                       'lineHeight' => 16, 'weight' => 600, 'letterSpacing' => '0.08em',
     *                                                                       'transform' => 'uppercase']]
     */
    public function __construct(
        array $colors = [],
        public string $fontFamily = 'Helvetica, Arial, sans-serif',
        public int $fontSize = 16,
        public int $lineHeight = 24,
        /** The column of the e-mail, px: <Container> */
        public int $containerWidth = 600,
        /** Screens up to it are phones, px */
        public int $mobileBreakpoint = 600,
        /** Of buttons, px */
        public int $radius = 6,
        public string $buttonPadding = '12px 24px',
        array $darkColors = [],
        /** Of the headings; the fontFamily if null */
        public ?string $headingFontFamily = null,
        array $headings = [],
        array $spacing = [],
        array $fonts = [],
        public array $components = [],
        public array $variants = [],
        /** More Tailwind for the e-mails of this theme: @utility font-15 { ... }, @theme { --font-serif: ... } */
        public string $tailwindCss = '',
        /** The stylesheet of the e-mails of this theme: .sheet { ... } of its CSS (ThemeCss), var(--color-x) of its tokens */
        public string $stylesheet = '',
        /**
         * What the e-mail says of its colors to the mail clients, the <meta name="color-scheme"> of its <head>:
         * "light dark": it has its own dark colors, the clients that read it do not invert it (the default);
         * "light only": the Gmail apps do not recolor it either, which they do with "light dark", and the clients
         * with the dark rules (Apple Mail, iOS) still apply the dark colors of the theme, by :root { color-scheme }
         * of its <style>. Without dark colors "light only" keeps the e-mail light where a client allows it.
         */
        public string $colorScheme = self::COLOR_SCHEME_LIGHT_DARK,
        array $textSizes = [],
    ) {
        if (!\in_array($colorScheme, [self::COLOR_SCHEME_LIGHT_DARK, self::COLOR_SCHEME_LIGHT_ONLY], true)) {
            throw new \InvalidArgumentException(\sprintf('The color scheme of a theme is "light dark" or "light only", not "%s"', $colorScheme));
        }
        $this->colors = [...self::DEFAULT_COLORS, ...$colors];
        $this->darkColors = $darkColors;

        $merged = self::DEFAULT_HEADINGS;
        foreach ($headings as $level => $heading) {
            $level = (int) $level;
            if (isset($merged[$level])) {
                $merged[$level] = [...$merged[$level], ...$heading];
            }
        }
        $this->headings = $merged;
        $sizes = self::DEFAULT_TEXT_SIZES;
        foreach ($textSizes as $name => $size) {
            $sizes[(string) $name] = [...$sizes[(string) $name] ?? ['size' => $fontSize, 'lineHeight' => $lineHeight], ...$size];
        }
        $this->textSizes = $sizes;
        $this->spacing = [...self::DEFAULT_SPACING, ...$spacing];

        $this->fonts = array_map(static fn (array $font): array => [
            'family' => (string) ($font['family'] ?? ''),
            'url' => (string) ($font['url'] ?? ''),
            'weight' => $font['weight'] ?? 400,
            'style' => (string) ($font['style'] ?? 'normal'),
            'format' => (string) ($font['format'] ?? self::fontFormat((string) ($font['url'] ?? ''))),
        ], $fonts);
    }

    /**
     * A token → its color, anything else as it is: color('primary') → "#4f46e5", color('#000') → "#000".
     */
    public function color(string $value): string
    {
        return $this->colors[$value] ?? $value;
    }

    public function hasDarkMode(): bool
    {
        return [] !== $this->darkColors;
    }

    /**
     * The class that switches a color given by a token in the dark mode: colorClass('bg', 'surface') → "lp-bg-surface".
     * "" for a color that is not a token or has no dark color: it stays as it is.
     *
     * @param 'bg'|'color'|'border' $property
     */
    public function colorClass(string $property, string $value): string
    {
        return isset($this->darkColors[$value], $this->colors[$value]) ? CssClass::of($property, $value) : '';
    }

    /**
     * Tokens of the spacing scale → px, the rest as it is: "md" → "16", "sm lg" → "8 24", "12px" → "12px".
     */
    public function space(mixed $value): string
    {
        $parts = preg_split('/\s+/', trim((string) $value)) ?: [];

        return implode(' ', array_map(
            fn (string $part): string => isset($this->spacing[$part]) ? (string) $this->spacing[$part] : $part,
            $parts,
        ));
    }

    /**
     * The styles of the built-in components that come from the tokens, the mobile rules included
     * (the widths and paddings for phones given by the props: ResponsiveCssProvider).
     * The rules of the dark mode are not inlined: darkCss().
     */
    public function css(): string
    {
        $color = fn (string $token): string => $this->colors[$token];
        $headings = [];
        $mobileHeadings = [];
        foreach ($this->headings as $level => $heading) {
            $headings[] = \sprintf(
                '.lp-h%d { font-size: %dpx; line-height: %dpx; font-weight: %s; }',
                $level,
                $heading['size'],
                $heading['lineHeight'],
                $heading['weight'],
            );
            if (isset($heading['mobileSize']) || isset($heading['mobileLineHeight'])) {
                $mobileHeadings[] = \sprintf(
                    '.lp-h%d { font-size: %dpx !important; line-height: %dpx !important; }',
                    $level,
                    $heading['mobileSize'] ?? $heading['size'],
                    // In proportion to the desktop one
                    $heading['mobileLineHeight'] ?? (int) round($heading['lineHeight'] * ($heading['mobileSize'] ?? $heading['size']) / max(1, $heading['size'])),
                );
            }
        }

        // <Text size="sm">: the sizes of the text, after .lp-text; the classes of the application win over them
        $textSizes = [];
        foreach ($this->textSizes as $name => $size) {
            $textSizes[] = \sprintf('.lp-text-%s { %s }', $name, implode(' ', array_filter([
                \sprintf('font-size: %dpx; line-height: %dpx;', $size['size'], $size['lineHeight']),
                isset($size['weight']) ? 'font-weight: '.$size['weight'].';' : '',
                isset($size['letterSpacing']) ? 'letter-spacing: '.$size['letterSpacing'].';' : '',
                isset($size['transform']) ? 'text-transform: '.$size['transform'].';' : '',
            ])));
            if (isset($size['mobileSize']) || isset($size['mobileLineHeight'])) {
                $mobileHeadings[] = \sprintf(
                    '.lp-text-%s { font-size: %dpx !important; line-height: %dpx !important; }',
                    $name,
                    $size['mobileSize'] ?? $size['size'],
                    $size['mobileLineHeight'] ?? (int) round($size['lineHeight'] * ($size['mobileSize'] ?? $size['size']) / max(1, $size['size'])),
                );
            }
        }

        return implode("\n", [
            \sprintf('.lp-body { background-color: %s; }', $color('background')),
            \sprintf(
                '.lp-body-cell { font-family: %s; font-size: %dpx; line-height: %dpx; color: %s; }',
                $this->fontFamily,
                $this->fontSize,
                $this->lineHeight,
                $color('text'),
            ),
            \sprintf('.lp-column { font-size: %dpx; line-height: %dpx; }', $this->fontSize, $this->lineHeight),
            \sprintf(
                '.lp-text { font-size: %dpx; line-height: %dpx; color: %s; }',
                $this->fontSize,
                $this->lineHeight,
                $color('text'),
            ),
            \sprintf('.lp-heading { font-family: %s; color: %s; }', $this->headingFontFamily ?? $this->fontFamily, $color('heading')),
            ...$headings,
            ...$textSizes,
            \sprintf('.lp-link { color: %s; }', $color('link')),
            // <Table>: its look, which a class of the table changes (.facts td { padding: 6px 0 })
            \sprintf('.lp-table td, .lp-table th { padding: 8px 12px; font-size: %dpx; line-height: %dpx; }', $this->fontSize, $this->lineHeight),
            \sprintf('.lp-table th { background-color: %s; color: %s; font-weight: bold; }', $color('background'), $color('heading')),
            \sprintf('.lp-table-foot td { font-weight: bold; color: %s; }', $color('heading')),
            \sprintf('.lp-table caption { padding: 0 0 8px; text-align: left; font-weight: bold; color: %s; }', $color('heading')),
            \sprintf('.lp-hr { border-top: 1px solid %s; }', $color('border')),
            \sprintf('.lp-button { font-family: %s; font-size: %dpx; font-weight: bold; }', $this->fontFamily, $this->fontSize),
            \sprintf('.lp-muted { color: %s; }', $color('muted')),
            \sprintf('.lp-code-inline, .lp-code-block { background-color: %s; }', $color('background')),
            // Of a highlighted <Code>: in the CSS, not inline, so that its classes (my-0) change it
            '.lp-code-highlight { margin: 16px 0; }',
            \sprintf('.lp-markdown blockquote, .lp-markdown th, .lp-markdown td { border-color: %s; }', $color('border')),
            \sprintf("@media only screen and (max-width: %dpx) {\n%s\n}", $this->mobileBreakpoint, implode("\n", [
                '.lp-container { width: 100% !important; }',
                '.lp-img-fluid { width: 100% !important; max-width: 100% !important; height: auto !important; }',
                '.lp-desktop-only { display: none !important; max-height: 0 !important; overflow: hidden !important; }',
                '.lp-mobile-only { display: block !important; max-height: none !important; overflow: visible !important; }',
                // The phone padding of a class is the one of the content, not of the cell too
                '.lp-background .lp-background-cell { padding: 0 !important; }',
                '.lp-grid-divider { border-left: 0 !important; border-right: 0 !important; }',
                ...$mobileHeadings,
            ])),
        ]);
    }

    /**
     * The rules of the dark mode, put into <head> as they are, not inlined:
     * - @media (prefers-color-scheme: dark): Apple Mail, iOS, Outlook for Mac and for phones, Samsung, Thunderbird;
     * - [data-ogsc] / [data-ogsb]: Outlook.com and Outlook for Windows 365, which mark the elements they recolor.
     * Gmail and Outlook for Windows (Word) recolor the e-mail on their own and ignore both.
     *
     * @param string|null $html only the classes of the tokens it has (lp-bg-surface...); all of them if null
     */
    public function darkCss(?string $html = null): string
    {
        // <DarkOnly>, <LightOnly>: shown and hidden in the dark mode, a theme with dark colors or not
        $visibility = [
            '.lp-dark-only { display: block !important; max-height: none !important; overflow: visible !important; }',
            '.lp-light-only { display: none !important; max-height: 0 !important; overflow: hidden !important; }',
        ];
        if (!$this->hasDarkMode()) {
            if (null !== $html && !str_contains($html, 'lp-dark-only') && !str_contains($html, 'lp-light-only')) {
                return '';
            }

            return \sprintf("@media (prefers-color-scheme: dark) {\n%s\n}\n%s", implode("\n", $visibility), implode("\n", array_map(static fn (string $rule): string => '[data-ogsc] '.$rule, $visibility)));
        }

        $text = [];
        $background = [];
        $dark = $this->darkColors;
        if (isset($dark['background'])) {
            // The page and the code of the background of the theme only: with a background of their own they keep it
            $background[] = \sprintf('.lp-body:not(.lp-own-bg), .lp-body-cell:not(.lp-own-bg), .lp-code-inline:not(.lp-code-own-bg), .lp-code-block:not(.lp-code-own-bg) { background-color: %s !important; }', $dark['background']);
        }
        if (isset($dark['text'])) {
            // A rule of its own: a mail client that does not know :not() drops this one only
            $text[] = ['.lp-body-cell:not(.lp-own-color)', \sprintf('color: %s !important;', $dark['text'])];
        }
        foreach (['text' => '.lp-text', 'heading' => '.lp-heading', 'link' => '.lp-link', 'muted' => '.lp-muted'] as $token => $selector) {
            if (isset($dark[$token])) {
                $text[] = [$selector, \sprintf('color: %s !important;', $dark[$token])];
            }
        }
        if (isset($dark['border'])) {
            // <Hr> has the class of the token (lp-border-border), the line of a Markdown text has none
            $text[] = ['.lp-markdown hr, .lp-markdown blockquote, .lp-markdown th, .lp-markdown td', \sprintf('border-color: %s !important;', $dark['border'])];
        }
        $used = static fn (string $class): bool => null === $html || 1 === preg_match('/(?<![\w-])'.preg_quote($class, '/').'(?![\w-])/', $html);
        // The classes of the components (lp-bg-surface) and the utilities of Tailwind of the same token (bg-surface,
        // text-primary, border-primary): the token is the color of Tailwind, so its class switches too
        $selectors = static fn (string ...$classes): string => implode(', ', array_map(
            static fn (string $class): string => '.'.$class,
            null === $html ? $classes : array_values(array_filter($classes, $used)),
        ));
        foreach ($dark as $token => $value) {
            if (!isset($this->colors[$token])) {
                continue;
            }
            if ('' !== $selector = $selectors(CssClass::of('bg', $token), 'bg-'.$token)) {
                $background[] = \sprintf('%s { background-color: %s !important; }', $selector, $value);
            }
            if ('' !== $selector = $selectors(CssClass::of('color', $token), 'text-'.$token)) {
                $text[] = [$selector, \sprintf('color: %s !important;', $value)];
            }
            if ('' !== $selector = $selectors(CssClass::of('border', $token), 'border-'.$token)) {
                $text[] = [$selector, \sprintf('border-color: %s !important;', $value)];
            }
        }

        $rules = [...$background];
        $outlook = [];
        foreach ($text as [$selector, $declaration]) {
            $rules[] = $selector.' { '.$declaration.' }';
            $outlook[] = self::prefix('[data-ogsc]', $selector).' { '.$declaration.' }';
        }
        foreach ($background as $rule) {
            [$selector, $declaration] = explode(' { ', $rule, 2);
            $outlook[] = self::prefix('[data-ogsb]', $selector).' { '.$declaration;
        }
        foreach ($visibility as $rule) {
            $rules[] = $rule;
            // Outlook.com marks the elements it recolors: the dark mode is on there
            $outlook[] = '[data-ogsc] '.$rule;
        }

        return \sprintf(":root { color-scheme: light dark; supported-color-schemes: light dark; }\n@media (prefers-color-scheme: dark) {\n%s\n}\n%s", implode("\n", $rules), implode("\n", $outlook));
    }

    /**
     * The dark mode of the rules of a stylesheet of the application whose colors are tokens: ".track { color:
     * var(--color-heading) }" → ".track { color: <the dark heading> !important }" in the dark mode, as darkCss() does
     * for the classes of the components. The light color is inlined, so without it a text, a background or a border
     * of a class stays light-mode colored on the dark background.
     * A color of the text or of a border that is not a token (color: #2a1a14) is the same in the dark mode: it is said
     * again, or the dark color of the component (.lp-text) takes its place on a background that did not change.
     * The rules of @media (prefers-color-scheme: dark) of the stylesheet come after them, with !important: without it
     * the inlined light colors win; for Outlook too. For <head>.
     */
    public function darkCssOf(string $css): string
    {
        if (!$this->hasDarkMode()) {
            return '';
        }

        $rules = [];
        $outlook = [];
        $own = ['', ''];
        foreach (\Typefoundry\Letterpress\Css\CssParser::blocks($css) as [$prelude, $body]) {
            if (str_starts_with($prelude, '@')) {
                if (1 === preg_match('/^@media\s+(?:(?:only\s+)?(?:screen|all)\s+and\s+)?\(\s*prefers-color-scheme\s*:\s*dark\s*\)$/i', $prelude)) {
                    [$dark, $darkOutlook] = $this->ownDarkRules($body);
                    $own[0] .= $dark;
                    $own[1] .= $darkOutlook;
                }
                continue;
            }
            $text = [];
            $background = [];
            foreach (explode(';', $body) as $declaration) {
                if (1 !== preg_match('/^\s*([\w-]+)\s*:(.*)$/s', $declaration, $m)) {
                    continue;
                }
                $property = strtolower($m[1]);
                if (1 !== preg_match_all('/var\(\s*--color-([\w-]+)\s*(?:,[^)]*)?\)/', $m[2], $tokens) || !isset($this->darkColors[$tokens[1][0]], $this->colors[$tokens[1][0]])) {
                    if (!str_contains($m[2], 'var(') && 1 === preg_match('/^(?:color|border(?:-(?:top|right|bottom|left))?(?:-color)?)$/', $property)
                        && 1 === preg_match('/#[0-9a-f]{3,8}\b|\b(?:rgb|hsl)a?\([^)]*\)|\b(?:white|black)\b/i', $m[2], $literal)) {
                        $text[] = ('color' === $property || str_ends_with($property, '-color') ? $property : $property.'-color').': '.$literal[0].' !important;';
                    }
                    continue;
                }
                $value = $this->darkColors[$tokens[1][0]];
                if (\in_array($property, ['background', 'background-color'], true)) {
                    $background[] = 'background-color: '.$value.' !important;';
                } elseif ('color' === $property || 1 === preg_match('/^(?:border(?:-(?:top|right|bottom|left))?|outline|text-decoration)-color$/', $property)) {
                    $text[] = $property.': '.$value.' !important;';
                } elseif (1 === preg_match('/^border(?:-(?:top|right|bottom|left))?$/', $property)) {
                    $text[] = $property.'-color: '.$value.' !important;';
                }
            }
            $selector = trim($prelude);
            if ([] !== $text || [] !== $background) {
                $rules[] = $selector.' { '.implode(' ', [...$background, ...$text]).' }';
            }
            if ([] !== $text) {
                $outlook[] = self::prefix('[data-ogsc]', $selector).' { '.implode(' ', $text).' }';
            }
            if ([] !== $background) {
                $outlook[] = self::prefix('[data-ogsb]', $selector).' { '.implode(' ', $background).' }';
            }
        }
        if ('' !== $own[0]) {
            $rules[] = trim($own[0]);
        }
        if ('' !== $own[1]) {
            $outlook[] = trim($own[1]);
        }
        if ([] === $rules) {
            return '';
        }

        return \sprintf("@media (prefers-color-scheme: dark) {\n%s\n}\n%s", implode("\n", $rules), implode("\n", $outlook));
    }

    /**
     * The rules of a @media (prefers-color-scheme: dark) of a stylesheet with !important, and their colors for Outlook.
     *
     * @return array{0: string, 1: string}
     */
    private function ownDarkRules(string $css): array
    {
        $rules = '';
        $outlook = '';
        foreach (\Typefoundry\Letterpress\Css\CssParser::blocks($css) as [$selector, $body]) {
            if (str_starts_with($selector, '@')) {
                continue;
            }
            $all = [];
            $text = [];
            $background = [];
            foreach (explode(';', $body) as $declaration) {
                if (1 !== preg_match('/^\s*([\w-]+)\s*:(.*)$/s', $declaration, $m)) {
                    continue;
                }
                // var(--color-x) is the dark color here
                $value = (string) preg_replace_callback(
                    '/var\(\s*--color-([\w-]+)\s*\)/',
                    fn (array $token): string => $this->darkColors[$token[1]] ?? $token[0],
                    trim((string) preg_replace('/\s*!\s*important\s*$/i', '', $m[2])),
                );
                $rule = $m[1].': '.$this->resolveVariables($value).' !important;';
                $all[] = $rule;
                if (1 === preg_match('/^background(?:-color)?$/i', $m[1])) {
                    $background[] = $rule;
                } elseif (1 === preg_match('/color$|^border/i', $m[1])) {
                    $text[] = $rule;
                }
            }
            if ([] === $all) {
                continue;
            }
            $rules .= $selector.' { '.implode(' ', $all)." }\n";
            if ([] !== $text) {
                $outlook .= self::prefix('[data-ogsc]', $selector).' { '.implode(' ', $text)." }\n";
            }
            if ([] !== $background) {
                $outlook .= self::prefix('[data-ogsb]', $selector).' { '.implode(' ', $background)." }\n";
            }
        }

        return [$rules, $outlook];
    }

    /** The fonts every Windows has: Word takes Times New Roman for the others */
    private const WINDOWS_FONTS = ['arial', 'arial black', 'calibri', 'cambria', 'candara', 'comic sans ms', 'consolas', 'constantia', 'corbel', 'courier new', 'georgia', 'impact', 'lucida console', 'lucida sans unicode', 'palatino linotype', 'segoe ui', 'tahoma', 'times new roman', 'trebuchet ms', 'verdana'];

    /**
     * What Word shows for a web font (mso-font-alt): the first font of Windows after it in the list it begins, else the
     * one of the generic family there; in the last list when no list begins with it.
     *
     * @internal
     */
    public static function windowsFont(string $family, string ...$lists): string
    {
        $fonts = [];
        foreach ($lists as $list) {
            $fonts = array_map(static fn (string $font): string => trim($font, " \t\n\r\"'"), explode(',', $list));
            if (0 === strcasecmp($fonts[0], $family)) {
                break;
            }
        }
        foreach ($fonts as $font) {
            if (\in_array(strtolower($font), self::WINDOWS_FONTS, true)) {
                return $font;
            }
        }

        return match (strtolower((string) end($fonts))) {
            'serif' => 'Times New Roman',
            'monospace' => 'Courier New',
            default => 'Arial',
        };
    }

    /**
     * @font-face of the web fonts of the theme, for <Head>. Web fonts work in few mail clients (Apple Mail,
     * iOS, some Android ones), the others take the next fonts of fontFamily; Outlook for Windows (Word) the mso-font-alt: windowsFont().
     */
    public function fontFaceCss(): string
    {
        $rules = [];
        foreach ($this->fonts as $font) {
            if ('' === $font['family'] || '' === $font['url']) {
                continue;
            }
            $rules[] = \sprintf(
                "@font-face { font-family: '%s'; font-style: %s; font-weight: %s; mso-font-alt: '%s'; src: url(%s) format('%s'); }",
                $font['family'],
                $font['style'],
                $font['weight'],
                self::windowsFont($font['family'], $this->headingFontFamily ?? '', $this->fontFamily),
                $font['url'],
                $font['format'],
            );
        }

        return implode("\n", $rules);
    }

    /**
     * @theme of Tailwind with the tokens: bg-primary, text-muted, font-sans, font-heading, text-base, p-md,
     * rounded-button, max-w-email.
     */
    public function tailwindTheme(): string
    {
        $variables = [];
        foreach ($this->colors as $token => $value) {
            $variables[] = \sprintf('--color-%s: %s;', $token, $value);
        }
        $variables[] = \sprintf('--font-sans: %s;', $this->fontFamily);
        $variables[] = \sprintf('--font-heading: %s;', $this->headingFontFamily ?? $this->fontFamily);
        $variables[] = \sprintf('--text-base: %dpx;', $this->fontSize);
        $variables[] = \sprintf('--text-base--line-height: %dpx;', $this->lineHeight);
        $utilities = [];
        foreach ($this->spacing as $name => $value) {
            // "none" is a keyword of Tailwind: --spacing-none would make leading-none 0px
            if ('none' === $name) {
                continue;
            }
            $variables[] = \sprintf('--spacing-%s: %dpx;', $name, $value);
            // --spacing-sm comes before --container-sm for w-sm and max-w-sm: they keep the sizes of Tailwind
            if (\in_array((string) $name, self::TAILWIND_CONTAINERS, true)) {
                foreach (['w' => 'width', 'min-w' => 'min-width', 'max-w' => 'max-width', 'basis' => 'flex-basis'] as $utility => $property) {
                    $utilities[] = \sprintf('@utility %s-%s { %s: var(--container-%s); }', $utility, $name, $property, $name);
                }
            }
        }
        $variables[] = \sprintf('--radius-button: %dpx;', $this->radius);
        $variables[] = \sprintf('--container-email: %dpx;', $this->containerWidth);

        return '@theme { '.implode(' ', $variables).' }'.([] !== $utilities ? ' '.implode(' ', $utilities) : '').('' !== trim($this->tailwindCss) ? "\n".$this->tailwindCss : '');
    }

    /**
     * The CSS variables of the theme, as tailwindTheme() names them: --color-primary, --font-sans, --text-base,
     * --spacing-md, --radius-button, --padding-button, --container-email, --breakpoint-mobile.
     *
     * @return array<string, string>
     */
    public function variables(): array
    {
        $variables = [];
        foreach ($this->colors as $token => $value) {
            $variables['--color-'.$token] = $value;
        }
        $variables['--font-sans'] = $this->fontFamily;
        $variables['--font-heading'] = $this->headingFontFamily ?? $this->fontFamily;
        $variables['--text-base'] = $this->fontSize.'px';
        $variables['--text-base--line-height'] = $this->lineHeight.'px';
        foreach ($this->spacing as $name => $value) {
            $variables['--spacing-'.$name] = $value.'px';
        }
        $variables['--radius-button'] = $this->radius.'px';
        $variables['--padding-button'] = $this->buttonPadding;
        $variables['--container-email'] = $this->containerWidth.'px';
        $variables['--breakpoint-mobile'] = $this->mobileBreakpoint.'px';

        return $variables;
    }

    /**
     * var(--color-surface) of CSS → the value of the theme: mail clients know no CSS variables. With $tokens, a
     * color is its token (surface), for the props of the boxes, which switch in the dark mode. An unknown one takes
     * its fallback, var(--x, 8px), or stays.
     */
    public function resolveVariables(string $css, bool $tokens = false): string
    {
        if (!str_contains($css, 'var(')) {
            return $css;
        }
        $variables = $this->variables();

        return (string) preg_replace_callback(
            '/var\(\s*(--[\w-]+)\s*(?:,\s*([^()]*(?:\([^()]*\)[^()]*)*))?\)/',
            function (array $m) use ($variables, $tokens): string {
                if ($tokens && 1 === preg_match('/^--color-([\w-]+)$/', $m[1], $color) && isset($this->colors[$color[1]])) {
                    return $color[1];
                }

                return $variables[$m[1]] ?? (isset($m[2]) && '' !== trim($m[2]) ? trim($m[2]) : $m[0]);
            },
            $css,
        );
    }

    private static function prefix(string $attribute, string $selectors): string
    {
        return implode(', ', array_map(
            static fn (string $selector): string => $attribute.' '.trim($selector),
            explode(',', $selectors),
        ));
    }

    private static function fontFormat(string $url): string
    {
        return match (strtolower(pathinfo((string) parse_url($url, \PHP_URL_PATH), \PATHINFO_EXTENSION))) {
            'woff' => 'woff',
            'ttf' => 'truetype',
            'otf' => 'opentype',
            default => 'woff2',
        };
    }
}
