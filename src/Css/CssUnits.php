<?php

namespace Typefoundry\Letterpress\Css;

/**
 * rem → px in the CSS of the e-mail: Outlook for Windows, and some webmails, do not know rem, and a rule of a
 * stylesheet keeps its rem when it is inlined or stays in <style> (@media, :hover). As the pixelBasedPreset of
 * React Email. A style="" written in the template is left as it is: the linter tells about its rem.
 */
final class CssUnits
{
    private const REM_PATTERN = '/(?<![\w.#-])(-?\d*\.?\d+)rem\b/i';

    public static function remToPx(string $css, int $rootFontSize = 16): string
    {
        if (false === stripos($css, 'rem')) {
            return $css;
        }

        return (string) preg_replace_callback(
            self::REM_PATTERN,
            static fn (array $m): string => self::number((float) $m[1] * $rootFontSize).'px',
            $css,
        );
    }

    /**
     * The same in the <style> tags of the HTML.
     */
    public static function remToPxInStyleTags(string $html, int $rootFontSize = 16): string
    {
        return (string) preg_replace_callback(
            '#(<style\b[^>]*>)(.*?)(</style>)#is',
            static fn (array $m): string => $m[1].self::remToPx($m[2], $rootFontSize).$m[3],
            $html,
        );
    }

    /**
     * 20.0 → "20", 18.4 → "18.4", -0 → "0".
     */
    private static function number(float $value): string
    {
        $number = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');

        return '-0' === $number ? '0' : $number;
    }
}
