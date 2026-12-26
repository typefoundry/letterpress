<?php

namespace Typefoundry\Letterpress\Theme;

use Typefoundry\Letterpress\Css\CssParser;

/**
 * A theme written as CSS, with the names of the variables of Tailwind 4 that the theme gives Tailwind
 * (Theme::tailwindTheme()):
 *
 *     @import "base.css";                                   the theme it changes: its rules first
 *
 *     @theme {
 *         --color-primary: #4f46e5;                         colors: bg-primary, background="primary"
 *         --font-sans: Inter, Arial, sans-serif;           fontFamily; --font-heading: headingFontFamily
 *         --text-base: 16px; --text-base--line-height: 24px;
 *         --text-h1: 32px; --text-h1--line-height: 40px; --text-h1--font-weight: 700;
 *         --text-h1--mobile: 26px; --text-h1--mobile-line-height: 32px;
 *         --spacing-md: 16px;                              the spacing: padding="md", p-md
 *         --radius-button: 8px; --padding-button: 12px 24px;
 *         --container-email: 600px; --breakpoint-mobile: 600px;
 *         --color-scheme: light only;   (the <meta name="color-scheme">: "light dark", the default, or "light only")
 *         --font-serif: Georgia, serif;                    any other variable: for Tailwind
 *     }
 *
 *     @media (prefers-color-scheme: dark) {
 *
 *         @theme { --color-primary: #818cf8; }            the dark colors
 *         .sheet { ... }                                   a rule of the dark mode
 *     }
 *
 *     @font-face { font-family: Inter; src: url(https://.../inter.woff2); font-weight: 400; }
 *
 *     @utility font-15 { font-size: 15px; }               Tailwind of the theme
 *     .sheet { padding: 32px; background-color: var(--color-surface); }   a class of the e-mails of the theme
 *
 * The rules (.sheet) are a stylesheet of the e-mails of the theme: inlined, their classes on a box are the props,
 * var(--color-surface) the token surface, which switches in the dark mode.
 */
final class ThemeCss
{
    /**
     * @return array{options: array<string, mixed>, tailwind: string, stylesheet: string, files: list<string>} the
     *                                                                                                         options as the ones of a theme of the configuration (colors, dark_colors, font_family...), the CSS for Tailwind, the
     *                                                                                                         stylesheet of the e-mails, the files read (with the imported ones)
     */
    public static function read(string $file): array
    {
        $files = [];
        $css = self::load($file, $files);

        return [...self::parse($css), 'files' => $files];
    }

    /**
     * A Theme of a CSS file, without the configuration of a framework:
     * EmailRendererBuilder::create()->setTheme(ThemeCss::theme('themes/shop.css')).
     *
     * @param array<string, array<string, mixed>>                $components the defaults of the props
     * @param array<string, array<string, array<string, mixed>>> $variants   component → variant → props
     */
    public static function theme(string $file, array $components = [], array $variants = []): Theme
    {
        $css = self::read($file);
        $o = $css['options'];
        $defaults = new Theme();

        return new Theme(
            colors: $o['colors'] ?? [],
            fontFamily: $o['font_family'] ?? $defaults->fontFamily,
            fontSize: $o['font_size'] ?? $defaults->fontSize,
            lineHeight: $o['line_height'] ?? $defaults->lineHeight,
            containerWidth: $o['container_width'] ?? $defaults->containerWidth,
            mobileBreakpoint: $o['mobile_breakpoint'] ?? $defaults->mobileBreakpoint,
            radius: $o['radius'] ?? $defaults->radius,
            buttonPadding: $o['button_padding'] ?? $defaults->buttonPadding,
            darkColors: $o['dark_colors'] ?? [],
            headingFontFamily: $o['heading_font_family'] ?? null,
            headings: array_map(static fn (array $heading): array => array_filter([
                'size' => $heading['size'] ?? null,
                'lineHeight' => $heading['line_height'] ?? null,
                'weight' => $heading['weight'] ?? null,
                'mobileSize' => $heading['mobile_size'] ?? null,
                'mobileLineHeight' => $heading['mobile_line_height'] ?? null,
            ], static fn (mixed $value): bool => null !== $value), $o['headings'] ?? []),
            spacing: $o['spacing'] ?? [],
            fonts: $o['fonts'] ?? [],
            components: $components,
            variants: $variants,
            tailwindCss: $css['tailwind'],
            stylesheet: $css['stylesheet'],
            colorScheme: $o['color_scheme'] ?? Theme::COLOR_SCHEME_LIGHT_DARK,
            textSizes: self::textSizes($o['text_sizes'] ?? []),
        );
    }

    /**
     * @return array{options: array<string, mixed>, tailwind: string, stylesheet: string}
     */
    public static function parse(string $css): array
    {
        $options = [];
        $tailwind = [];
        $stylesheet = [];

        foreach (CssParser::blocks($css) as [$prelude, $body]) {
            $at = strtolower((string) preg_replace('/^(@[\w-]+).*$/s', '$1', $prelude));
            if ('@theme' === $at) {
                self::variables($body, $options, false);
                $tailwind[] = $prelude.' {'.$body.'}';
            } elseif ('@media' === $at && 1 === preg_match('/prefers-color-scheme\s*:\s*dark/i', $prelude)) {
                $rules = [];
                foreach (CssParser::blocks($body) as [$inner, $innerBody]) {
                    if (str_starts_with($inner, '@theme') || ':root' === $inner) {
                        self::variables($innerBody, $options, true);
                    } else {
                        $rules[] = $inner.' {'.$innerBody.'}';
                    }
                }
                if ([] !== $rules) {
                    $stylesheet[] = $prelude." {\n".implode("\n", $rules)."\n}";
                }
            } elseif ('@font-face' === $at) {
                $font = self::font($body);
                if (null !== $font) {
                    $options['fonts'][] = $font;
                }
            } elseif (\in_array($at, ['@utility', '@custom-variant', '@variant', '@plugin', '@source'], true)) {
                $tailwind[] = $prelude.' {'.$body.'}';
            } elseif ('' !== $prelude) {
                $stylesheet[] = $prelude.' {'.$body.'}';
            }
        }

        return ['options' => $options, 'tailwind' => implode("\n", $tailwind), 'stylesheet' => implode("\n", $stylesheet)];
    }

    /**
     * The stylesheet of a theme over the one of the theme it extends: a rule of the theme replaces the rule of the same
     * selector of the parent (in the same @media), the others of the parent stay, the ones of the theme come after.
     * A theme gives the whole look of its classes, nothing of the parent leaks into it: .sheet { border-radius: 0 }
     * of a theme without a border is not a .sheet with the border of the parent.
     */
    public static function extend(string $parent, string $theme): string
    {
        if ('' === trim($parent)) {
            return $theme;
        }
        if ('' === trim($theme)) {
            return $parent;
        }
        $given = [];
        foreach (self::blocks($theme) as $block) {
            foreach ($block['rules'] as $rule) {
                $given[$block['media']."\0".$rule['selector']] = true;
            }
        }

        $kept = [];
        foreach (self::blocks($parent) as $block) {
            if (null === $block['rules']) {
                $kept[] = $block['css'];
                continue;
            }
            $rules = array_filter($block['rules'], static fn (array $rule): bool => !isset($given[$block['media']."\0".$rule['selector']]));
            if ([] === $rules) {
                continue;
            }
            $css = implode("\n", array_map(static fn (array $rule): string => $rule['css'], $rules));
            $kept[] = '' === $block['media'] ? $css : $block['media']." {\n".$css."\n}";
        }

        return trim(implode("\n", $kept))."\n".$theme;
    }

    /**
     * The top-level blocks of a stylesheet: the rules (media ''), the @media with their rules, the other at-rules as
     * they are (rules null): @font-face, @supports...
     *
     * @return list<array{media: string, css: string, rules: list<array{selector: string, css: string}>|null}>
     */
    private static function blocks(string $css): array
    {
        $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
        $blocks = [];
        foreach (self::split($css) as [$prelude, $body, $whole]) {
            if (str_starts_with($prelude, '@media')) {
                $media = (string) preg_replace('/\s+/', ' ', $prelude);
                $rules = [];
                foreach (self::split($body) as [$selector, , $rule]) {
                    $rules[] = ['selector' => self::selector($selector), 'css' => $rule];
                }
                $blocks[] = ['media' => $media, 'css' => $whole, 'rules' => $rules];
            } elseif (str_starts_with($prelude, '@')) {
                $blocks[] = ['media' => '', 'css' => $whole, 'rules' => null];
            } else {
                $blocks[] = ['media' => '', 'css' => $whole, 'rules' => [['selector' => self::selector($prelude), 'css' => $whole]]];
            }
        }

        return $blocks;
    }

    /**
     * prelude { body } of the top level of a piece of CSS, the braces inside the body counted.
     *
     * @return list<array{0: string, 1: string, 2: string}> the prelude, the body, the whole block
     */
    private static function split(string $css): array
    {
        $parts = [];
        $length = \strlen($css);
        $start = 0;
        for ($i = 0; $i < $length; ++$i) {
            if ('{' !== $css[$i]) {
                continue;
            }
            $depth = 0;
            for ($j = $i; $j < $length; ++$j) {
                $depth += match ($css[$j]) {
                    '{' => 1, '}' => -1, default => 0,
                };
                if (0 === $depth) {
                    break;
                }
            }
            $prelude = trim(substr($css, $start, $i - $start), " \t\n\r;");
            $parts[] = [$prelude, substr($css, $i + 1, $j - $i - 1), $prelude.' {'.substr($css, $i + 1, $j - $i - 1).'}'];
            $start = $i = $j + 1;
        }

        return $parts;
    }

    /** a.b,  .c → a.b,.c: the same selector however it is written */
    private static function selector(string $selector): string
    {
        return (string) preg_replace(['/\s+/', '/\s*([,>+~])\s*/'], [' ', '$1'], trim($selector));
    }

    /**
     * The file with its @import in place, each once.
     *
     * @param list<string> $files
     */
    private static function load(string $file, array &$files): string
    {
        $path = realpath($file);
        if (false === $path || !is_file($path)) {
            throw new \InvalidArgumentException(\sprintf('No CSS of a theme "%s"', $file));
        }
        if (\in_array($path, $files, true)) {
            return '';
        }
        $files[] = $path;
        $css = (string) file_get_contents($path);

        return (string) preg_replace_callback(
            '/@import\s+(?:url\()?\s*["\']?([^"\')\s;]+)["\']?\s*\)?\s*;/i',
            static function (array $m) use ($path, &$files): string {
                return str_contains($m[1], '://') || 'tailwindcss' === $m[1]
                    ? ''
                    : self::load(str_starts_with($m[1], '/') ? $m[1] : \dirname($path).'/'.$m[1], $files);
            },
            $css,
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function variables(string $body, array &$options, bool $dark): void
    {
        preg_match_all('/(--[\w-]+)\s*:\s*([^;]+?)\s*(?:;|$)/', $body, $matches, \PREG_SET_ORDER);
        foreach ($matches as [, $name, $value]) {
            if ('--color-scheme' === $name) {
                if (!$dark) {
                    $options['color_scheme'] = strtolower(trim($value));
                }
                continue;
            }
            if (1 === preg_match('/^--color-([\w-]+)$/', $name, $m)) {
                $options[$dark ? 'dark_colors' : 'colors'][$m[1]] = $value;
                continue;
            }
            if ($dark) {
                continue;
            }
            $px = static fn (string $value): int => (int) round((float) $value);
            match (true) {
                '--font-sans' === $name => $options['font_family'] = $value,
                '--font-heading' === $name => $options['heading_font_family'] = $value,
                '--text-base' === $name => $options['font_size'] = $px($value),
                '--text-base--line-height' === $name => $options['line_height'] = $px($value),
                '--radius-button' === $name => $options['radius'] = $px($value),
                '--padding-button' === $name => $options['button_padding'] = $value,
                '--container-email' === $name => $options['container_width'] = $px($value),
                '--breakpoint-mobile' === $name => $options['mobile_breakpoint'] = $px($value),
                1 === preg_match('/^--spacing-([\w-]+)$/', $name, $m) => $options['spacing'][$m[1]] = $px($value),
                1 === preg_match('/^--text-h([1-6])(--(line-height|font-weight|mobile|mobile-line-height))?$/', $name, $m) => $options['headings'][(int) $m[1]][match ($m[3] ?? '') {
                    'line-height' => 'line_height',
                    'font-weight' => 'weight',
                    'mobile' => 'mobile_size',
                    'mobile-line-height' => 'mobile_line_height',
                    default => 'size',
                }] = 'font-weight' === ($m[3] ?? '') && !is_numeric($value) ? $value : $px($value),
                // --text-sm, --text-eyebrow--letter-spacing: the sizes of <Text size="...">
                1 === preg_match('/^--text-((?:(?!--)[\w-])+)(?:--(line-height|font-weight|letter-spacing|text-transform|mobile|mobile-line-height))?$/', $name, $m)
                    && 'base' !== $m[1] => $options['text_sizes'][$m[1]][match ($m[2] ?? '') {
                        'line-height' => 'lineHeight',
                        'font-weight' => 'weight',
                        'letter-spacing' => 'letterSpacing',
                        'text-transform' => 'transform',
                        'mobile' => 'mobileSize',
                        'mobile-line-height' => 'mobileLineHeight',
                        default => 'size',
                    }] = trim($value),
                default => null,
            };
        }
    }

    /**
     * The sizes of the text as the CSS writes them → px: 14px, 0.875rem; a line height without a unit is a share of
     * the size (1.5), as in CSS and Tailwind.
     *
     * @param array<string, array<string, string>> $sizes
     *
     * @return array<string, array<string, int|string>>
     */
    private static function textSizes(array $sizes): array
    {
        $px = static function (string $value): int {
            $value = trim((string) preg_replace('/^calc\((.*)\)$/i', '$1', trim($value)));

            return (int) round((float) $value * (str_ends_with($value, 'rem') || str_ends_with($value, 'em') ? 16 : 1));
        };
        $result = [];
        foreach ($sizes as $name => $size) {
            $item = [];
            foreach ($size as $key => $value) {
                $item[$key] = match ($key) {
                    'size', 'mobileSize' => $px($value),
                    'lineHeight', 'mobileLineHeight' => is_numeric($value) && (float) $value < 4
                        ? (int) round((float) $value * $px($size['lineHeight' === $key ? 'size' : 'mobileSize'] ?? $size['size'] ?? '16'))
                        : $px($value),
                    'weight' => is_numeric($value) ? (int) $value : $value,
                    default => $value,
                };
            }
            $result[$name] = $item;
        }

        return $result;
    }

    /**
     * @return array{family: string, url: string, weight: int|string, style?: string, format?: string}|null
     */
    private static function font(string $body): ?array
    {
        if (1 !== preg_match('/font-family\s*:\s*["\']?([^;"\']+)["\']?\s*(?:;|$)/', $body, $family)
            || 1 !== preg_match('/src\s*:\s*url\(\s*["\']?([^"\')]+)["\']?\s*\)(?:\s*format\(\s*["\']?([\w-]+)["\']?\s*\))?/', $body, $src)) {
            return null;
        }
        $font = ['family' => trim($family[1]), 'url' => $src[1], 'weight' => 400];
        if (1 === preg_match('/font-weight\s*:\s*(\w+(?:\s+\w+)?)/', $body, $weight)) {
            // "100 900": the range of a variable font, one file for all the weights
            $font['weight'] = is_numeric($weight[1]) ? (int) $weight[1] : (string) preg_replace('/\s+/', ' ', $weight[1]);
        }
        if (1 === preg_match('/font-style\s*:\s*(\w+)/', $body, $style)) {
            $font['style'] = $style[1];
        }
        if ('' !== ($src[2] ?? '')) {
            $font['format'] = $src[2];
        }

        return $font;
    }
}
