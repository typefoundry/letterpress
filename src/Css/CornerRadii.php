<?php

namespace Typefoundry\Letterpress\Css;

/**
 * border-radius: 14px 0 0 14px → border-top-left-radius: 14px; border-top-right-radius: 0; … in the style="" of the
 * HTML. The reading pane of the new Outlook for Windows rewrites a message after it is shown and keeps the first of
 * several values: all four corners became round, or none. The properties of the corners stay as they are. One value for
 * all the corners is left, and so is <style>: @media is not applied there.
 */
final class CornerRadii
{
    private const CORNERS = ['top-left', 'top-right', 'bottom-right', 'bottom-left'];

    /** Lengths only: an ellipse (10px / 20px), calc() and the constructions of a template engine stay */
    private const PATTERN = '/(?<=[";\s])border-radius:\s*([\d.]+(?:[a-z]+|%)?(?:\s+[\d.]+(?:[a-z]+|%)?){1,3})(\s*!important)?\s*(?=[;"])/i';

    public static function toLonghand(string $html): string
    {
        if (false === stripos($html, 'border-radius')) {
            return $html;
        }

        return (string) preg_replace_callback(
            '/(?<=\s)style="[^"]*"/i',
            static fn (array $style): string => (string) preg_replace_callback(self::PATTERN, self::corners(...), $style[0]),
            $html,
        );
    }

    /**
     * @param array<int, string> $m
     */
    private static function corners(array $m): string
    {
        $values = preg_split('/\s+/', trim($m[1])) ?: [];
        $important = isset($m[2]) && '' !== $m[2] ? ' !important' : '';
        if (1 === \count(array_unique($values))) {
            return 'border-radius: '.$values[0].$important;
        }
        // As in CSS: the right top as the left top, the right bottom as the left top, the left bottom as the right top
        $values[1] ??= $values[0];
        $values[2] ??= $values[0];
        $values[3] ??= $values[1];

        return implode('; ', array_map(
            static fn (string $corner, string $value): string => 'border-'.$corner.'-radius: '.$value.$important,
            self::CORNERS,
            $values,
        ));
    }
}
