<?php

namespace Typefoundry\Letterpress\Inspection\Compatibility;

use Typefoundry\Letterpress\Css\CssParser;
use Typefoundry\Letterpress\Infrastructure\Compatibility\CanIEmail;

/**
 * Finds the features of Can I email in a built e-mail: the CSS properties, values, units, functions, at-rules and
 * selectors, the HTML elements and attributes, the image formats. Regular expressions over the HTML, not a parser.
 *
 * The code for Outlook only (<!--[if mso]>...<![endif]-->) is skipped: it is made for the Outlook it is for.
 */
final class FeatureDetector
{
    /** Properties of their own slug, by a prefix: margin-top → css-margin */
    private const PROPERTY_GROUPS = [
        '/^margin-(?:top|right|bottom|left)$/' => 'css-margin',
        '/^padding-(?:top|right|bottom|left)$/' => 'css-padding',
        '/^margin-(?:inline|block)$/' => 'css-margin-inline-block',
        '/^margin-inline-(?:start|end)$/' => 'css-margin-inline-start-end',
        '/^margin-block-(?:start|end)$/' => 'css-margin-block-start-end',
        '/^padding-(?:inline|block)$/' => 'css-padding-inline-block',
        '/^padding-inline-(?:start|end)$/' => 'css-padding-inline-start-end',
        '/^padding-block-(?:start|end)$/' => 'css-padding-block-start-end',
        '/^border-(?:top|right|bottom|left)-(?:left|right)-radius$/' => 'css-border-radius',
        '/^border-(?:start|end)-(?:start|end)-radius$/' => 'css-border-radius-logical',
        '/^border-(?:top|right|bottom|left)(?:-(?:color|width|style))?$|^border-(?:color|width|style)$/' => 'css-border',
        '/^border-(?:inline|block)$/' => 'css-border-inline-block',
        '/^border-(?:inline|block)-(?:color|width|style)$/' => 'css-border-inline-block-longhand',
        '/^border-(?:inline|block)-(?:start|end)/' => 'css-border-inline-block-individual',
        '/^(?:left|right|top|bottom)$/' => 'css-left-right-top-bottom',
        '/^(?:row-|column-)?gap$/' => 'css-gap',
        '/^grid-template/' => 'css-grid-template',
        '/^column-(?:width|rule|span|fill)|^columns$/' => 'css-column-layout-properties',
        '/^(?:block-size|inline-size)$/' => 'css-block-inline-size',
    ];

    /** A function or a keyword in a value → slug */
    private const VALUE_FEATURES = [
        '/!\s*important/i' => 'css-important',
        '/\brgba\(/i' => 'css-rgba',
        '/\brgb\(/i' => 'css-rgb',
        '/\blinear-gradient\(/i' => 'css-linear-gradient',
        '/\bradial-gradient\(/i' => 'css-radial-gradient',
        '/\bconic-gradient\(/i' => 'css-conic-gradient',
        '/\bcalc\(/i' => 'css-unit-calc',
        '/(?<![\w-])min\(/i' => 'css-function-min',
        '/(?<![\w-])max\(/i' => 'css-function-max',
        '/\bclamp\(/i' => 'css-function-clamp',
        '/\blight-dark\(/i' => 'css-function-light-dark',
        '/\b(?:oklch|oklab|lch|lab)\(/i' => 'css-modern-color',
        '/\bvar\(\s*--/i' => 'css-variables',
        '/\b(?:fit|min|max)-content\b/i' => 'css-intrinsic-size',
        '/(?<![\w-])initial\b/i' => 'css-unit-initial',
    ];

    private const UNIT_PATTERN = '/(?<![\w#.-])-?\d*\.?\d+(rem|em|ex|ch|vh|vw|vmin|vmax|pt|pc|cm|mm|in|px|%)(?![\w-])/i';
    private const UNITS = ['%' => 'css-unit-percent'];

    /** A media feature → slug */
    private const MEDIA_FEATURES = [
        '/prefers-color-scheme/i' => 'css-at-media-prefers-color-scheme',
        '/prefers-reduced-motion/i' => 'css-at-media-prefers-reduced-motion',
        '/\((?:any-)?hover\b/i' => 'css-at-media-hover',
        '/\borientation\b/i' => 'css-at-media-orientation',
        '/device-pixel-ratio/i' => 'css-at-media-device-pixel-ratio',
    ];

    private const AT_RULES = ['font-face' => 'css-at-font-face', 'import' => 'css-at-import', 'keyframes' => 'css-at-keyframes', 'supports' => 'css-at-supports', 'media' => 'css-at-media'];

    private const PSEUDO_CLASSES = [
        'nth-last-of-type', 'nth-last-child', 'nth-of-type', 'nth-child', 'first-of-type', 'last-of-type', 'only-of-type',
        'first-child', 'last-child', 'only-child', 'focus-visible', 'focus-within', 'hover', 'active', 'focus', 'visited',
        'link', 'checked', 'default', 'target', 'not', 'has', 'lang',
    ];
    private const PSEUDO_ELEMENTS = ['before', 'after', 'first-letter', 'first-line', 'marker', 'placeholder'];

    private const SEMANTIC_ELEMENTS = ['article', 'aside', 'details', 'figcaption', 'figure', 'footer', 'header', 'main', 'mark', 'nav', 'section', 'summary', 'time'];

    /** An attribute → slug */
    private const ATTRIBUTES = [
        'align' => 'html-align', 'valign' => 'html-valign', 'background' => 'html-background', 'cellpadding' => 'html-cellpadding',
        'cellspacing' => 'html-cellspacing', 'width' => 'html-width', 'height' => 'html-height', 'dir' => 'html-dir',
        'lang' => 'html-lang', 'role' => 'html-role', 'target' => 'html-target', 'srcset' => 'html-srcset', 'sizes' => 'html-srcset',
        'loading' => 'html-loading-attribute', 'hidden' => 'html-hidden', 'required' => 'html-required', 'popover' => 'html-popover',
        'inert' => 'css-inert-attribute', 'aria-describedby' => 'html-aria-describedby', 'aria-hidden' => 'html-aria-hidden',
        'aria-labelledby' => 'html-aria-labelledby', 'aria-label' => 'html-aria-label', 'aria-live' => 'html-aria-live',
        'commandfor' => 'html-command-attribute',
    ];

    private const IMAGE_FORMATS = [
        'jpg' => 'image-jpg', 'jpeg' => 'image-jpg', 'png' => 'image-png', 'gif' => 'image-gif', 'webp' => 'image-webp',
        'svg' => 'image-svg', 'avif' => 'image-avif', 'bmp' => 'image-bmp', 'ico' => 'image-ico', 'tif' => 'image-tiff',
        'tiff' => 'image-tiff', 'heif' => 'image-heif', 'heic' => 'image-heif', 'apng' => 'image-apng', 'mp4' => 'image-mp4',
    ];

    /** @var array<string, array{count: int, where: string}> */
    private array $found = [];

    public function __construct(
        private readonly CanIEmail $data = new CanIEmail(),
    ) {
    }

    /**
     * @return array<string, array{count: int, where: string}> slug → how many times, the first place
     */
    public function detect(string $html): array
    {
        $this->found = [];
        // Not the code for Outlook only: <!--[if mso]>...<![endif]-->
        $html = (string) preg_replace('/<!--\[if\s[^\]]*mso[^\]]*\]>.*?<!\[endif\]-->/is', '', $html);

        $this->styleSheets($html);
        $this->inlineStyles($html);
        $this->elements($html);

        return $this->found;
    }

    private function styleSheets(string $html): void
    {
        preg_match_all('#<style[^>]*>(.*?)</style>#is', $html, $blocks);
        foreach ($blocks[1] as $css) {
            $this->add('html-style', '<style>');
            if (str_contains($css, '/*')) {
                $this->add('css-comments', '<style>: /* */');
            }
            // @media (...) {, @font-face {, @import ...;
            foreach (CssParser::atRules($css) as ['name' => $name, 'condition' => $condition]) {
                $where = '<style>: '.self::shorten(trim('@'.$name.$condition));
                if (isset(self::AT_RULES[strtolower($name)])) {
                    $this->add(self::AT_RULES[strtolower($name)], $where);
                }
                if ('media' === strtolower($name)) {
                    foreach (self::MEDIA_FEATURES as $pattern => $slug) {
                        if (1 === preg_match($pattern, $condition)) {
                            $this->add($slug, $where);
                        }
                    }
                }
            }
            // The rules: selector { declarations }, the ones in @media… too; @font-face is not a selector
            foreach (CssParser::rules($css) as ['selectors' => $selector, 'declarations' => $declarations]) {
                $selector = trim($selector);
                $where = '<style>: '.self::shorten($selector.' { '.trim($declarations).' }');
                if ('' !== $selector && '@' !== $selector[0]) {
                    $this->selectors($selector, $where);
                }
                $this->declarations($declarations, $where);
            }
        }
    }

    private function inlineStyles(string $html): void
    {
        preg_match_all('/<([a-z][a-z0-9]*)\b[^>]*?\sstyle\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $html, $styles, \PREG_SET_ORDER);
        foreach ($styles as $match) {
            $style = html_entity_decode('' !== ($match[3] ?? '') ? $match[3] : ($match[4] ?? ''), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
            $this->declarations($style, \sprintf('<%s style="%s">', strtolower($match[1]), self::shorten($style)));
        }
    }

    private function declarations(string $declarations, string $where): void
    {
        foreach (explode(';', $declarations) as $declaration) {
            if (!str_contains($declaration, ':')) {
                continue;
            }
            [$property, $value] = array_map('trim', explode(':', $declaration, 2));
            $property = strtolower($property);
            // mso-*, -webkit-*: for one client, made for it
            if ('' === $property || str_starts_with($property, '-') || str_starts_with($property, 'mso-')) {
                continue;
            }

            $this->property($property, $value, $where);

            foreach (self::VALUE_FEATURES as $pattern => $slug) {
                if (1 === preg_match($pattern, $value)) {
                    $this->add($slug, $where);
                }
            }
            if (1 === preg_match('/\b(?:system-ui|ui-serif|ui-sans-serif|ui-rounded|ui-monospace)\b/i', $value) && str_starts_with($property, 'font')) {
                $this->add('css-sytem-ui', $where);
            }
            preg_match_all(self::UNIT_PATTERN, $value, $units);
            foreach (array_unique(array_map('strtolower', $units[1])) as $unit) {
                $this->add(self::UNITS[$unit] ?? 'css-unit-'.$unit, $where);
            }
            if (preg_match_all('/url\(\s*[\'"]?([^\'")]+)/i', $value, $urls)) {
                foreach ($urls[1] as $url) {
                    $this->image($url, $where);
                }
            }
        }
    }

    private function property(string $property, string $value, string $where): void
    {
        $value = strtolower($value);
        if ('display' === $property) {
            $this->add('css-display', $where);
            if (1 === preg_match('/^(?:inline-)?flex\b/', $value)) {
                $this->add('css-display-flex', $where);
            } elseif (1 === preg_match('/^(?:inline-)?grid\b/', $value)) {
                $this->add('css-display-grid', $where);
            } elseif (str_starts_with($value, 'none')) {
                $this->add('css-display-none', $where);
            }

            return;
        }
        if ('flex-direction' === $property) {
            if (str_starts_with($value, 'column')) {
                $this->add('css-flex-direction', $where);
            }

            return;
        }
        if ('flex-wrap' === $property) {
            if (str_starts_with($value, 'wrap')) {
                $this->add('css-flex-wrap', $where);
            }

            return;
        }
        if ($this->data->has('css-'.$property)) {
            $this->add('css-'.$property, $where);

            return;
        }
        foreach (self::PROPERTY_GROUPS as $pattern => $slug) {
            if (1 === preg_match($pattern, $property)) {
                $this->add($slug, $where);

                return;
            }
        }
    }

    private function selectors(string $selectors, string $where): void
    {
        if (str_contains($selectors, ',')) {
            $this->add('css-selector-grouping', $where);
        }
        foreach (explode(',', $selectors) as $selector) {
            $selector = trim($selector);
            if ('' === $selector) {
                continue;
            }
            // Without the arguments of :not(), :lang()... and the attribute selectors
            $plain = (string) preg_replace(['/\([^)]*\)/', '/\[[^\]]*\]/'], ['()', '[]'], $selector);

            if (str_contains($plain, '[]')) {
                $this->add('css-selector-attribute', $where);
            }
            if (1 === preg_match('/#[A-Za-z_-]/', $plain)) {
                $this->add('css-selector-id', $where);
            }
            if (str_contains($plain, '*')) {
                $this->add('css-selector-universal', $where);
            }
            if (str_contains($plain, '>')) {
                $this->add('css-selector-child', $where);
            }
            if (str_contains($plain, '+')) {
                $this->add('css-selector-adjacent-sibling', $where);
            }
            if (str_contains($plain, '~')) {
                $this->add('css-selector-general-sibling', $where);
            }
            if (1 === preg_match('/[\w\])]\s+[\w.#*:\[]/', $plain)) {
                $this->add('css-selector-descendant', $where);
            }
            if (str_contains($plain, '.')) {
                $this->add('css-selector-class', $where);
            }
            if (1 === preg_match('/(?:^|[\s>+~])[a-z][a-z0-9]*/i', $plain)) {
                $this->add('css-selector-type', $where);
            }
            // .a.b, a.b, .a#b
            if (1 === preg_match('/[\w\]](?:\.|#)[A-Za-z_-]/', $plain)) {
                $this->add('css-selector-chaining', $where);
            }
            preg_match_all('/::?([a-z-]+)/i', $plain, $pseudos);
            foreach (array_unique(array_map('strtolower', $pseudos[1])) as $pseudo) {
                if (\in_array($pseudo, self::PSEUDO_ELEMENTS, true)) {
                    $this->add('css-pseudo-element-'.$pseudo, $where);
                } elseif (\in_array($pseudo, self::PSEUDO_CLASSES, true)) {
                    $this->add('css-pseudo-class-'.$pseudo, $where);
                }
            }
        }
    }

    private function elements(string $html): void
    {
        if (1 === preg_match('/^\s*<!DOCTYPE\s+html\s*>/i', $html)) {
            $this->add('html-doctype', '<!DOCTYPE html>');
        }
        if (1 === preg_match('/<!--(?!\[if)/', $html)) {
            $this->add('html-comments', '<!-- -->');
        }

        preg_match_all('/<([a-z][a-z0-9]*)\b([^>]*)>/i', $html, $tags, \PREG_SET_ORDER);
        foreach ($tags as [$tag, $name, $attributes]) {
            $name = strtolower($name);
            $where = self::shorten($tag);

            if (1 === preg_match('/^h[1-6]$/', $name)) {
                $this->add('html-h1-h6', $where);
            } elseif (\in_array($name, ['ul', 'ol', 'dl'], true)) {
                $this->add('html-lists', $where);
            } elseif (\in_array($name, self::SEMANTIC_ELEMENTS, true)) {
                $this->add('html-semantics', $where);
            } elseif ('input' === $name) {
                $type = strtolower(self::attribute($attributes, 'type') ?? 'text');
                $this->add('html-input-'.$type, $where);
            } elseif ('button' === $name) {
                $type = strtolower(self::attribute($attributes, 'type') ?? 'submit');
                $this->add('html-button-'.$type, $where);
            } elseif ('map' === $name) {
                $this->add('html-image-maps', $where);
            } elseif ('meta' === $name && 'color-scheme' === strtolower((string) self::attribute($attributes, 'name'))) {
                $this->add('html-meta-color-scheme', $where);
            } else {
                $this->add('html-'.$name, $where);
            }

            // The names of the attributes, not the words of their values
            $attributeNames = (string) preg_replace('/=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/', '=', $attributes);
            preg_match_all('/\s([a-z][a-z0-9-]*)(?=\s*=|\s|\/|$)/i', $attributeNames, $names);
            foreach (array_unique(array_map('strtolower', $names[1])) as $attribute) {
                if (isset(self::ATTRIBUTES[$attribute])) {
                    $this->add(self::ATTRIBUTES[$attribute], $where);
                }
            }

            if ('a' === $name) {
                $href = (string) self::attribute($attributes, 'href');
                if (str_starts_with($href, '#') && '#' !== $href) {
                    $this->add('html-anchor-links', $where);
                } elseif (str_starts_with(strtolower($href), 'mailto:')) {
                    $this->add('html-mailto-links', $where);
                }
            }
            if ('img' === $name && null !== ($src = self::attribute($attributes, 'src'))) {
                $this->image($src, $where);
            }
        }
    }

    private function image(string $url, string $where): void
    {
        if (str_starts_with(strtolower($url), 'data:image')) {
            $this->add('image-base64', $where);

            return;
        }
        $path = strtolower((string) parse_url($url, \PHP_URL_PATH));
        $extension = pathinfo($path, \PATHINFO_EXTENSION);
        if (isset(self::IMAGE_FORMATS[$extension])) {
            $this->add(self::IMAGE_FORMATS[$extension], $where);
        }
    }

    private function add(string $slug, string $where): void
    {
        if (!$this->data->has($slug)) {
            return;
        }
        if (isset($this->found[$slug])) {
            ++$this->found[$slug]['count'];
        } else {
            $this->found[$slug] = ['count' => 1, 'where' => $where];
        }
    }

    private static function attribute(string $attributes, string $name): ?string
    {
        if (1 !== preg_match('/\s'.preg_quote($name, '/').'\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $attributes, $m)) {
            return null;
        }

        return html_entity_decode($m[1] ?: ($m[2] ?? '') ?: ($m[3] ?? ''), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
    }

    private static function shorten(string $text): string
    {
        $text = (string) preg_replace('/\s+/', ' ', $text);

        return mb_strlen($text) > 90 ? mb_substr($text, 0, 87).'...' : $text;
    }
}
