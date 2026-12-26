<?php

namespace Typefoundry\Letterpress\Inspection\Lint;

use Symfony\Component\CssSelector\CssSelectorConverter;
use Symfony\Component\CssSelector\Exception\ExceptionInterface;
use Symfony\Component\CssSelector\Parser\Parser;
use Typefoundry\Letterpress\Css\CssParser;

/**
 * The texts that can be read in the light mode and not in the dark one: a box with a light background of its own and no
 * color of its text gets the light text of the dark mode of the theme.
 *
 * The rules of @media (prefers-color-scheme: dark) of the built HTML are applied to its style="", then the color of
 * each text is compared with the background it is on. For the preview, not for each e-mail sent: it reads the whole
 * document.
 */
final class DarkModeLinter
{
    /** The contrast of WCAG for a large text; under it no text is comfortable to read */
    private const MIN_CONTRAST = 3.0;

    private const MAX_WARNINGS = 5;

    private const NAMED_COLORS = ['black' => '000000', 'white' => 'ffffff', 'red' => 'ff0000', 'green' => '008000', 'blue' => '0000ff', 'gray' => '808080', 'grey' => '808080', 'silver' => 'c0c0c0', 'yellow' => 'ffff00', 'orange' => 'ffa500'];

    /**
     * @return list<EmailWarning>
     */
    public function lint(string $html): array
    {
        $rules = self::darkRules($html);
        if ([] === $rules) {
            return [];
        }

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, \LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $body = $document->getElementsByTagName('body')->item(0);
        if (null === $body) {
            return [];
        }

        $dark = self::matches($document, $rules);
        /** @var array<string, array{text: string, color: string, background: string, contrast: float, box: string, count: int}> $found */
        $found = [];
        $this->walk($body, ['color' => null, 'background' => null, 'box' => ''], ['color' => null, 'background' => null, 'box' => ''], $dark, $found);

        $warnings = [];
        foreach (\array_slice($found, 0, self::MAX_WARNINGS) as ['text' => $text, 'color' => $color, 'background' => $background, 'contrast' => $contrast, 'box' => $box, 'count' => $count]) {
            $rule = '' !== $box ? '.'.$box : 'the box';
            $warnings[] = new EmailWarning(
                EmailWarning::WARNING,
                \sprintf('Hard to read in the dark mode%s: the text is %s on %s, a contrast of %s', '' !== $box ? ', .'.$box : '', $color, $background, number_format($contrast, 1, '.', '')),
                \sprintf('Found: "%s". Give %s a color for its text next to its background, or a dark background of its own: @media (prefers-color-scheme: dark) { %s { background-color: …; } }.', $text, $rule, '' !== $box ? $rule : '.name'),
                $count,
            );
        }

        return $warnings;
    }

    /**
     * @param array{color: string|null, background: string|null, box: string}                                                 $light what the element inherits in the light mode
     * @param array{color: string|null, background: string|null, box: string}                                                 $night and in the dark one; an empty background is an image: not known
     * @param \SplObjectStorage<\DOMElement, array<string, string>>                                                           $dark
     * @param array<string, array{text: string, color: string, background: string, contrast: float, box: string, count: int}> $found
     */
    private function walk(\DOMElement $element, array $light, array $night, \SplObjectStorage $dark, array &$found): void
    {
        if (\in_array($element->tagName, ['style', 'script', 'title'], true)) {
            return;
        }
        $styles = self::declarations($element->getAttribute('style'));
        $night = self::inherit($element, [...$styles, ...($dark[$element] ?? [])], $night);
        // Hidden in the dark mode: <LightOnly>, the preview text
        if (null === $night) {
            return;
        }
        // Shown in the dark mode only: the light one has nothing to say of it
        $light = self::inherit($element, ['display' => 'block', ...array_diff_key($styles, ['display' => true])], $light) ?? $light;

        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $this->walk($child, $light, $night, $dark, $found);
                continue;
            }
            $text = $child instanceof \DOMText ? trim((string) preg_replace('/[\s\x{00A0}\x{200B}-\x{200F}\x{FEFF}]+/u', ' ', $child->data)) : '';
            // A sign alone (a dot, an arrow) is a decoration
            if (mb_strlen($text) < 2) {
                continue;
            }
            $contrast = self::contrast($night['color'], $night['background']);
            // As pale in the light mode: the design, not the dark mode
            if (null === $contrast || $contrast >= self::MIN_CONTRAST || (self::contrast($light['color'], $light['background']) ?? self::MIN_CONTRAST) < self::MIN_CONTRAST) {
                continue;
            }
            // One for a box: its heading and its paragraphs have the same cause, the palest is told
            $key = $night['box'].' '.$night['background'];
            $count = ($found[$key]['count'] ?? 0) + 1;
            if (isset($found[$key]) && $found[$key]['contrast'] <= $contrast) {
                $found[$key]['count'] = $count;
                continue;
            }
            $found[$key] = [
                'text' => mb_strlen($text) > 60 ? mb_substr($text, 0, 59).'…' : $text,
                'color' => (string) $night['color'],
                'background' => (string) $night['background'],
                'contrast' => $contrast,
                'box' => $night['box'],
                'count' => $count,
            ];
        }
    }

    /**
     * @param array<string, string>                                           $styles
     * @param array{color: string|null, background: string|null, box: string} $parent
     *
     * @return array{color: string|null, background: string|null, box: string}|null null for a hidden element
     */
    private static function inherit(\DOMElement $element, array $styles, array $parent): ?array
    {
        if ('none' === strtolower($styles['display'] ?? '')) {
            return null;
        }
        if (isset($styles['color'])) {
            $parent['color'] = self::hex($styles['color']) ?? ('inherit' === strtolower($styles['color']) ? $parent['color'] : null);
        }

        $image = ($styles['background-image'] ?? '').' '.($styles['background'] ?? '');
        $background = $styles['background-color'] ?? $styles['background'] ?? '';
        if (1 === preg_match('/url\(|gradient\(/i', $image)) {
            return ['background' => null, 'box' => ''] + $parent;
        }
        if ('' === $background || 1 === preg_match('/^(?:transparent|none|inherit|initial)\b/i', $background)) {
            return $parent;
        }
        $color = self::hex($background);
        $box = '';
        foreach (preg_split('/\s+/', $element->getAttribute('class')) ?: [] as $class) {
            // The class of the author, not one of the components
            if ('' !== $class && !str_starts_with($class, 'lp-')) {
                $box = $class;
                break;
            }
        }

        return ['background' => $color, 'box' => $box] + $parent;
    }

    /**
     * The rules of the dark mode that every screen gets, not the ones for a width.
     *
     * @return list<array{string, array<string, string>}> selector, its !important declarations
     */
    private static function darkRules(string $html): array
    {
        $rules = [];
        preg_match_all('#<style[^>]*>(.*?)</style>#is', $html, $blocks);
        foreach ($blocks[1] as $block) {
            foreach (CssParser::rules($block) as ['selectors' => $selectors, 'declarations' => $declarations, 'media' => $media]) {
                if (1 !== preg_match('/prefers-color-scheme\s*:\s*dark/i', $media) || 1 === preg_match('/width|height|\bnot\b/i', $media)) {
                    continue;
                }
                $declarations = array_intersect_key(self::declarations($declarations, true), array_flip(['color', 'background', 'background-color', 'background-image', 'display']));
                if ([] === $declarations) {
                    continue;
                }
                foreach (CssParser::selectors($selectors) as $selector) {
                    $rules[] = [$selector, $declarations];
                }
            }
        }

        return $rules;
    }

    /**
     * @param list<array{string, array<string, string>}> $rules
     *
     * @return \SplObjectStorage<\DOMElement, array<string, string>>
     */
    private static function matches(\DOMDocument $document, array $rules): \SplObjectStorage
    {
        $converter = new CssSelectorConverter();
        $parser = new Parser();
        $xpath = new \DOMXPath($document);
        $sorted = [];
        foreach ($rules as $order => [$selector, $declarations]) {
            try {
                $sorted[] = [$parser->parse($selector)[0]->getSpecificity()->getValue(), $order, $converter->toXPath($selector), $declarations];
            } catch (ExceptionInterface) {
                // :hover and the like: not the state of an e-mail opened
            }
        }
        usort($sorted, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        /** @var \SplObjectStorage<\DOMElement, array<string, string>> $matches */
        $matches = new \SplObjectStorage();
        foreach ($sorted as [, , $path, $declarations]) {
            foreach ($xpath->query($path) ?: [] as $element) {
                if (!$element instanceof \DOMElement) {
                    continue;
                }
                $styles = $matches[$element] ?? [];
                // The later shorthand resets the color before it
                if (isset($declarations['background'])) {
                    unset($styles['background-color'], $styles['background-image']);
                    $declarations += ['background-color' => $declarations['background'], 'background-image' => 'none'];
                }
                $matches[$element] = [...$styles, ...$declarations];
            }
        }

        return $matches;
    }

    /**
     * @return array<string, string>
     */
    private static function declarations(string $css, bool $importantOnly = false): array
    {
        $result = [];
        foreach (explode(';', $css) as $declaration) {
            [$name, $value] = [...explode(':', $declaration, 2), ''];
            $important = 1 === preg_match('/!\s*important\s*$/i', $value);
            if ($importantOnly && !$important) {
                continue;
            }
            $value = trim((string) preg_replace('/!\s*important\s*$/i', '', $value));
            if ('' !== $value) {
                $result[strtolower(trim($name))] = $value;
            }
        }

        return $result;
    }

    /** #rrggbb of a color, of the first one of background: #fff none; null for one not known (a transparency, a name) */
    private static function hex(string $color): ?string
    {
        if (1 === preg_match('/#([0-9a-f]{6})\b/i', $color, $m)) {
            return '#'.strtolower($m[1]);
        }
        if (1 === preg_match('/#([0-9a-f])([0-9a-f])([0-9a-f])\b/i', $color, $m)) {
            return strtolower('#'.$m[1].$m[1].$m[2].$m[2].$m[3].$m[3]);
        }
        if (1 === preg_match('/^rgb\(\s*(\d{1,3})[\s,]+(\d{1,3})[\s,]+(\d{1,3})\s*\)/i', $color, $m)) {
            return \sprintf('#%02x%02x%02x', min(255, (int) $m[1]), min(255, (int) $m[2]), min(255, (int) $m[3]));
        }
        $name = self::NAMED_COLORS[strtolower(trim($color))] ?? null;

        return null !== $name ? '#'.$name : null;
    }

    /** The contrast of WCAG, 1 to 21 */
    private static function contrast(?string $color, ?string $background): ?float
    {
        if (null === $color || null === $background) {
            return null;
        }
        $luminance = static function (string $hex): float {
            [$r, $g, $b] = array_map(static function (string $part): float {
                $value = hexdec($part) / 255;

                return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            }, str_split(substr($hex, 1), 2));

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        };
        $a = $luminance($color);
        $b = $luminance($background);

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }
}
