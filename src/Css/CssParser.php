<?php

namespace Typefoundry\Letterpress\Css;

/**
 * The structure of a stylesheet, the one reading of CSS of the engine (the classes that are props, the CSS of a theme,
 * the checks): the blocks and their nesting, the rules with the at-rule they are in. Not the values: the declarations
 * stay text. Comments are removed; a brace or a semicolon in a string ("}", url("a;b")) or escaped is not syntax.
 *
 * @internal
 */
final class CssParser
{
    /** @var array<string, list<array{selectors: string, declarations: string, media: string}>> the rules of a CSS */
    private static array $rules = [];

    private const CACHE = 64;

    /**
     * The CSS without its comments; the strings are kept as they are.
     */
    public static function withoutComments(string $css): string
    {
        if (!str_contains($css, '/*')) {
            return $css;
        }
        $result = '';
        $length = \strlen($css);
        $quote = null;
        for ($i = 0; $i < $length; ++$i) {
            $char = $css[$i];
            if (null !== $quote) {
                $result .= $char;
                if ('\\' === $char && $i + 1 < $length) {
                    $result .= $css[++$i];
                } elseif ($char === $quote) {
                    $quote = null;
                }
            } elseif ('"' === $char || "'" === $char) {
                $quote = $char;
                $result .= $char;
            } elseif ('/' === $char && '*' === ($css[$i + 1] ?? '')) {
                $end = strpos($css, '*/', $i + 2);
                $i = false === $end ? $length : $end + 1;
            } else {
                $result .= $char;
            }
        }

        return $result;
    }

    /**
     * The blocks of the top level: [prelude, body], ".card" and "padding: 8px", "@media (max-width: 600px)" and the
     * rules in it. A statement without a block (@import, @charset) is skipped.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function blocks(string $css): array
    {
        $css = self::withoutComments($css);
        $blocks = [];
        $length = \strlen($css);
        $start = 0;
        $depth = 0;
        $open = 0;
        $quote = null;
        for ($i = 0; $i < $length; ++$i) {
            $char = $css[$i];
            if (null !== $quote) {
                if ('\\' === $char) {
                    ++$i;
                } elseif ($char === $quote) {
                    $quote = null;
                }
            } elseif ('\\' === $char) {
                ++$i;
            } elseif ('"' === $char || "'" === $char) {
                $quote = $char;
            } elseif ('{' === $char) {
                if (0 === $depth) {
                    $open = $i;
                }
                ++$depth;
            } elseif ('}' === $char && $depth > 0) {
                --$depth;
                if (0 === $depth) {
                    $blocks[] = [trim(substr($css, $start, $open - $start)), substr($css, $open + 1, $i - $open - 1)];
                    $start = $i + 1;
                }
            } elseif (';' === $char && 0 === $depth) {
                $start = $i + 1;
            }
        }

        return $blocks;
    }

    /**
     * Every block of declarations, the ones in @media, @supports… too: its selectors (or its at-rule: @font-face),
     * its declarations, and the prelude of the at-rule it is in ('' at the top level).
     *
     * @return list<array{selectors: string, declarations: string, media: string}>
     */
    public static function rules(string $css): array
    {
        $key = hash('xxh128', $css);
        if (isset(self::$rules[$key])) {
            return self::$rules[$key];
        }
        $rules = [];
        $walk = static function (string $css, string $media) use (&$walk, &$rules): void {
            foreach (self::blocks($css) as [$prelude, $body]) {
                if (str_starts_with($prelude, '@') && self::hasBlocks($body)) {
                    $walk($body, '' !== $media ? $media.' '.$prelude : $prelude);
                } else {
                    $rules[] = ['selectors' => $prelude, 'declarations' => $body, 'media' => $media];
                }
            }
        };
        $walk($css, '');

        if (\count(self::$rules) >= self::CACHE) {
            self::$rules = [];
        }

        return self::$rules[$key] = $rules;
    }

    /**
     * The at-rules of the CSS, the nested ones and the statements too: the name ("media") and the condition
     * (" (max-width: 600px)").
     *
     * @return list<array{name: string, condition: string}>
     */
    public static function atRules(string $css): array
    {
        preg_match_all('/@([\w-]+)([^{;]*)/', self::withoutComments($css), $matches, \PREG_SET_ORDER);

        return array_map(static fn (array $match): array => ['name' => $match[1], 'condition' => $match[2]], $matches);
    }

    /**
     * The selectors of a list: ".a, .b > .c" → [".a", ".b > .c"]; a comma that is escaped (.text-\[rgb\(1\,2\,3\)\]),
     * in parentheses (:is(.a, .b)) or in a string is not a separator.
     *
     * @return list<string>
     */
    public static function selectors(string $list): array
    {
        $selectors = [];
        $current = '';
        $depth = 0;
        $quote = null;
        $length = \strlen($list);
        for ($i = 0; $i < $length; ++$i) {
            $char = $list[$i];
            if ('\\' === $char && $i + 1 < $length) {
                $current .= $char.$list[++$i];
                continue;
            }
            if (null !== $quote) {
                $quote = $char === $quote ? null : $quote;
            } elseif ('"' === $char || "'" === $char) {
                $quote = $char;
            } elseif ('(' === $char || '[' === $char) {
                ++$depth;
            } elseif ((')' === $char || ']' === $char) && $depth > 0) {
                --$depth;
            } elseif (',' === $char && 0 === $depth) {
                $selectors[] = trim($current);
                $current = '';
                continue;
            }
            $current .= $char;
        }
        $selectors[] = trim($current);

        return array_values(array_filter($selectors, static fn (string $selector): bool => '' !== $selector));
    }

    /**
     * A body of rules (of @media), not of declarations (of @font-face).
     */
    private static function hasBlocks(string $body): bool
    {
        return [] !== self::blocks($body);
    }
}
