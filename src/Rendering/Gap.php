<?php

namespace Typefoundry\Letterpress\Rendering;

/**
 * gap: 16px or gap: 8px 24px of the CSS of a class: between the lines, then between the columns; one value is both.
 * Each one px or a token of the spacing of the theme.
 */
final class Gap
{
    /**
     * @return array{string, string} between the lines, between the columns; '' when not given
     */
    public static function of(mixed $gap): array
    {
        $values = preg_split('/\s+/', trim(\is_scalar($gap) ? (string) $gap : ''), -1, \PREG_SPLIT_NO_EMPTY) ?: [];

        return [$values[0] ?? '', $values[1] ?? $values[0] ?? ''];
    }

    /**
     * A gap given, 0 too.
     */
    public static function given(mixed $gap): bool
    {
        return \is_int($gap) ? $gap > 0 : '' !== trim(\is_scalar($gap) ? (string) $gap : '');
    }

    /**
     * Two values: the lines have a gap of their own.
     */
    public static function hasTwo(mixed $gap): bool
    {
        return \is_string($gap) && 1 === preg_match('/^\s*\S+\s+\S+\s*$/', $gap);
    }
}
