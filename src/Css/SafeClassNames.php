<?php

namespace Typefoundry\Letterpress\Css;

/**
 * The class names with characters a selector has to escape (mobile:mt-0, w-1/2, mobile:!block, p-[10px], 2xl:p-4)
 * renamed in the class="" of the tags and in the selectors of <style>: mobile-mt-0, w-1-2, mobile-i-block. Gmail
 * drops a rule whose selector has an escaped character (.mobile\:mt-0), so a mobile: class of Tailwind did nothing
 * there. As safeClassNames of Maizzle.
 *
 * Only the classes of the tags are renamed: a selector of a class the HTML has not is left as it is.
 */
final class SafeClassNames
{
    /** What a character becomes; any other one that is not a letter, a digit, - or _ becomes "-" */
    private const REPLACEMENTS = [
        ':' => '-',
        '/' => '-',
        '\\' => '-',
        '!' => 'i-',
        '.' => '_',
        '%' => 'pc',
        '#' => '_',
        ',' => '_',
        '[' => '',
        ']' => '',
        '(' => '',
        ')' => '',
        '"' => '',
        "'" => '',
        '+' => 'p-',
        '*' => 'x-',
        '&' => 'and-',
        '=' => 'eq-',
        '<' => 'lt-',
        '>' => 'gt-',
        '@' => 'at-',
        '?' => 'q-',
    ];

    private const CLASS_ATTRIBUTE = '/(\sclass\s*=\s*)(?:"([^"]*)"|\'([^\']*)\')/i';

    /** A class selector of CSS: .name, its characters escaped (\:, \/, \31 ) */
    private const CLASS_SELECTOR = '/\.(-?(?:[_a-zA-Z]|[^\x00-\x7F]|\\\\[0-9a-fA-F]{1,6}[ \t]?|\\\\[^\r\n\f0-9a-fA-F])(?:[_a-zA-Z0-9-]|[^\x00-\x7F]|\\\\[0-9a-fA-F]{1,6}[ \t]?|\\\\[^\r\n\f0-9a-fA-F])*)/';

    public function rename(string $html): string
    {
        $map = self::map($html);
        if ([] === $map) {
            return $html;
        }

        $html = (string) preg_replace_callback(
            self::CLASS_ATTRIBUTE,
            static function (array $m) use ($map): string {
                $quote = isset($m[3]) ? "'" : '"';
                $value = $m[3] ?? $m[2];

                return $m[1].$quote.(string) preg_replace_callback(
                    '/[^\s]+/',
                    static function (array $c) use ($map): string {
                        $name = html_entity_decode($c[0], \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

                        return isset($map[$name]) ? $map[$name] : $c[0];
                    },
                    $value,
                ).$quote;
            },
            $html,
        );

        return (string) preg_replace_callback(
            '#(<style\b[^>]*>)(.*?)(</style>)#is',
            static fn (array $m): string => $m[1].self::renameInCss($m[2], $map).$m[3],
            $html,
        );
    }

    /**
     * The selectors of the CSS with the classes renamed; the declarations are left as they are.
     *
     * @param array<string, string> $map
     */
    public static function renameInCss(string $css, array $map): string
    {
        // The selector is what comes before {, after } or ; or the start: not a value (url(a.png), .5em)
        return (string) preg_replace_callback(
            '/(^|[{};])([^{};]*)(?=\{)/',
            static fn (array $m): string => $m[1].self::renameInSelector($m[2], $map),
            $css,
        );
    }

    /**
     * .mobile\:p-4 → .mobile-p-4; [class*="dark:border-"] → [class*="dark-border-"], as the classes it looks for are
     * renamed character by character.
     *
     * @param array<string, string> $map
     */
    private static function renameInSelector(string $selector, array $map): string
    {
        $selector = (string) preg_replace_callback(
            '/(\[\s*class\s*[~*^$|]?=\s*)(["\'])(.*?)\2/i',
            static fn (array $m): string => $m[1].$m[2].self::safeCharacters(self::unescape($m[3])).$m[2],
            $selector,
        );

        return (string) preg_replace_callback(
            self::CLASS_SELECTOR,
            static function (array $c) use ($map): string {
                $name = self::unescape($c[1]);

                return isset($map[$name]) ? '.'.$map[$name] : $c[0];
            },
            $selector,
        );
    }

    /**
     * mobile:!block → mobile-i-block; a name that starts with a digit gets "_" before it.
     */
    public static function safe(string $name): string
    {
        $safe = self::safeCharacters($name);
        if (1 === preg_match('/^-?\d|^--|^-?$/', $safe)) {
            $safe = '_'.$safe;
        }

        return $safe;
    }

    /**
     * Each character that is not safe replaced: what a part of a class name becomes in the safe name.
     */
    private static function safeCharacters(string $name): string
    {
        $safe = '';
        foreach (mb_str_split($name) as $char) {
            if (1 === preg_match('/^[a-zA-Z0-9_-]$/', $char) || \strlen($char) > 1) {
                $safe .= $char;
            } else {
                $safe .= self::REPLACEMENTS[$char] ?? '-';
            }
        }

        return $safe;
    }

    /**
     * The classes of the tags that are not safe → their new names, each new name a class the HTML has not.
     *
     * @return array<string, string>
     */
    private static function map(string $html): array
    {
        preg_match_all(self::CLASS_ATTRIBUTE, $html, $matches);
        $classes = [];
        foreach ([...$matches[2], ...$matches[3]] as $value) {
            foreach (preg_split('/\s+/', html_entity_decode($value, \ENT_QUOTES | \ENT_HTML5, 'UTF-8'), -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $class) {
                $classes[$class] = true;
            }
        }

        $map = [];
        foreach (array_keys($classes) as $class) {
            $class = (string) $class;
            $safe = self::safe($class);
            if ($safe === $class) {
                continue;
            }
            // Not a class of the tags or of another renamed one: mobile:p-4 and mobile-p-4 stay two classes
            $name = $safe;
            for ($i = 2; isset($classes[$name]) || \in_array($name, $map, true); ++$i) {
                $name = $safe.'-'.$i;
            }
            $map[$class] = $name;
        }

        return $map;
    }

    /**
     * mobile\:mt-0 → mobile:mt-0, \32 xl → 2xl.
     */
    private static function unescape(string $name): string
    {
        return (string) preg_replace_callback(
            '/\\\\(?:([0-9a-fA-F]{1,6})[ \t]?|(.))/su',
            static fn (array $m): string => '' !== $m[1] ? mb_chr((int) hexdec($m[1])) : $m[2],
            $name,
        );
    }
}
