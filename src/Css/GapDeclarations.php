<?php

namespace Typefoundry\Letterpress\Css;

/**
 * gap of a class without display: flex or grid is the gap of a box between the components inside it
 * (Rendering\Stack), read when the e-mail is rendered: out of the CSS before it is inlined, as it is no CSS of the
 * mail clients (a gap of a flex is left: the linter reports it).
 */
final class GapDeclarations
{
    public static function strip(string $css): string
    {
        if (1 !== preg_match('/(?:row-|column-)?gap\s*:/i', $css)) {
            return $css;
        }

        return (string) preg_replace_callback(
            '/\{([^{}]*)\}/',
            static function (array $rule): string {
                if (1 === preg_match('/(?:^|;)\s*display\s*:\s*(?:inline-)?(?:flex|grid)\b/i', $rule[1])) {
                    return $rule[0];
                }

                return '{'.preg_replace('/(?:^|(?<=;))\s*(?:row-|column-)?gap\s*:[^;{}]*;?/i', '', $rule[1]).'}';
            },
            $css,
        );
    }
}
