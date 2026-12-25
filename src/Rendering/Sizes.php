<?php

namespace Typefoundry\Letterpress\Rendering;

use Typefoundry\Letterpress\Css\CssClass;

/**
 * The sizes of the boxes in px: the widths of the columns (Outlook needs them as numbers), the paddings and their
 * classes on phones.
 *
 * @internal
 */
final class Sizes
{
    /**
     * Width of a column, px: "50%" of the row, "200px", "200"; nothing: the row shared by the columns.
     */
    public static function columnWidth(mixed $width, mixed $rowWidth, mixed $columns): int
    {
        $rowWidth = (int) $rowWidth;
        $width = trim((string) $width);

        if ('' === $width) {
            return (int) floor($rowWidth / max(1, (int) $columns));
        }
        if (str_ends_with($width, '%')) {
            return (int) floor($rowWidth * (float) rtrim($width, '%') / 100);
        }

        return min($rowWidth, (int) preg_replace('/px$/', '', $width));
    }

    /**
     * The width of each column without width: what the columns with one leave of the row, shared equally
     * (["120", ""] in a row of 536: 416). Null: no such column, or no room left (the columns are shared equally then,
     * and the check of the row says that they do not fit).
     *
     * @param mixed $widths list<string>: the width="..." of each column, "" without it
     */
    public static function autoColumnWidth(mixed $widths, mixed $rowWidth): ?int
    {
        if (!\is_array($widths) || [] === $widths) {
            return null;
        }
        $rowWidth = (int) $rowWidth;
        $fixed = 0;
        $auto = 0;
        foreach ($widths as $width) {
            if ('' === trim((string) $width)) {
                ++$auto;
            } else {
                $fixed += self::columnWidth($width, $rowWidth, 1);
            }
        }
        if (0 === $auto || $fixed >= $rowWidth) {
            return null;
        }

        return (int) floor(($rowWidth - $fixed) / $auto);
    }

    /**
     * A width as a share of the row, %: "50%", "1/3", "full", "200px" or "200" of the row; null without one ('' or
     * a value that is not a width).
     */
    public static function share(mixed $width, mixed $rowWidth): ?float
    {
        $width = strtolower(trim((string) $width));
        $rowWidth = (float) $rowWidth;

        return match (true) {
            '' === $width => null,
            'full' === $width => 100.0,
            1 === preg_match('#^(\d+)/(\d+)$#', $width, $fraction) => (int) $fraction[2] > 0 ? (int) $fraction[1] / (int) $fraction[2] * 100 : null,
            1 === preg_match('/^(\d+(?:\.\d+)?)%$/', $width, $number) => (float) $number[1],
            1 === preg_match('/^(\d+(?:\.\d+)?)(?:px)?$/', $width, $number) => $rowWidth > 0 ? (float) $number[1] / $rowWidth * 100 : null,
            default => null,
        };
    }

    /**
     * How the columns of a row share it, by their widths and margin-left: they wrap when together they are over
     * the row (the ones without a width too when the others fill it); auto: the share of a column without a width,
     * % of what the others leave; 0 when they leave nothing (the rest of its line).
     *
     * @param list<array{0: string, 1: string, 2?: string}> $sizes the width and the margin-left of each column, '' without one
     *
     * @return array{wraps: bool, offset: bool, auto: float}
     */
    public static function rowLayout(array $sizes, mixed $rowWidth): array
    {
        $sum = 0.0;
        $auto = 0;
        $offset = false;
        foreach ($sizes as [$width, $margin]) {
            $share = self::share($width, $rowWidth);
            if (null === $share) {
                ++$auto;
            } else {
                $sum += $share;
            }
            $room = self::share($margin, $rowWidth);
            if (null !== $room && $room > 0) {
                $sum += $room;
                $offset = true;
            }
        }
        // 1/3 three times is 99.9999%: a hundredth of a percent is not a wrap
        $left = 100 - $sum;

        return [
            'wraps' => $left < -0.01 || ($auto > 0 && $left < 0.01),
            'offset' => $offset,
            'auto' => $auto > 0 && $left >= 0.01 ? $left / $auto : 0.0,
        ];
    }

    /**
     * Whether a column of the row has a width of its own on phones: other than the 100% of one under another.
     *
     * @param list<array{0: string, 1: string, 2?: string}> $sizes the width on phones of each column third, '' without one
     */
    public static function mobileWidths(array $sizes): bool
    {
        foreach ($sizes as $size) {
            $width = strtolower(trim($size[2] ?? ''));
            $share = self::share($width, 0);
            if ('' !== $width && (null === $share || $share < 100)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The class of the width of a column on phones, its rule is made by ResponsiveCssProvider:
     * "40%" → "lp-mw-40p", "33.3333%" → "lp-mw-33_3333p", "120px" or "120" → "lp-mw-120px", "1/3" or "full"
     * as in Tailwind, "auto" → the share of the row it has on the desktop. Nothing or a wrong value: "".
     */
    public static function mobileWidthClass(mixed $width, mixed $columnWidth = 0, mixed $rowWidth = 0): string
    {
        $width = strtolower(trim((string) $width));
        $rowWidth = (float) $rowWidth;

        $percent = match (true) {
            '' === $width => null,
            'full' === $width => 100.0,
            'auto' === $width => $rowWidth > 0 ? (float) $columnWidth / $rowWidth * 100 : null,
            1 === preg_match('#^(\d+)/(\d+)$#', $width, $fraction) => (int) $fraction[2] > 0
                ? (int) $fraction[1] / (int) $fraction[2] * 100
                : null,
            1 === preg_match('/^(\d+(?:\.\d+)?)%$/', $width, $number) => (float) $number[1],
            default => null,
        };
        if (null !== $percent) {
            return CssClass::of('mw', self::classNumber(min(100.0, $percent)).'p');
        }
        if (1 === preg_match('/^(\d+(?:\.\d+)?)(?:px)?$/', $width, $number)) {
            return CssClass::of('mw', self::classNumber((float) $number[1]).'px');
        }

        return '';
    }

    /**
     * The class of the padding on phones, its rule is made by ResponsiveCssProvider:
     * "16 24" → "lp-mp-16-24", "0" → "lp-mp-0". Nothing: "".
     */
    /**
     * Lengths in px: "1.5rem 5%" → "24 30" with a basis of 600; rem of 16px, em of the font size, % of the basis
     * (the width of the box around, as CSS counts the padding); without a basis % stays. A part that is not a
     * length stays as it is.
     */
    public static function toPx(string $values, int $basis = 0, int $fontSize = 16): string
    {
        return implode(' ', array_map(
            static function (string $part) use ($basis, $fontSize): string {
                // % without a basis stays: it is counted at the render, of the box around
                if (1 !== preg_match('/^(-?\d*\.?\d+)(px|rem|em|%)?$/', $part, $m) || ('%' === ($m[2] ?? '') && $basis <= 0)) {
                    return $part;
                }
                $number = (float) $m[1];

                return (string) (int) round(match ($m[2] ?? '') {
                    'rem' => $number * 16,
                    'em' => $number * $fontSize,
                    '%' => $number * $basis / 100,
                    default => $number,
                });
            },
            preg_split('/\s+/', trim($values)) ?: [],
        ));
    }

    public static function mobilePaddingClass(mixed $padding): string
    {
        $padding = trim((string) $padding);
        if ('' === $padding) {
            return '';
        }
        $values = self::values($padding);

        return CssClass::of('mp', ...([] === $values ? ['0'] : \array_slice($values, 0, 4)));
    }

    /**
     * The left and right padding together, px: "32" → 64, "16 24" → 48, "8px 16px 8px 4px" → 20.
     */
    public static function horizontalPadding(mixed $padding): int
    {
        $values = self::values($padding);

        return match (\count($values)) {
            0 => 0,
            1 => 2 * $values[0],
            2, 3 => 2 * $values[1],
            default => $values[1] + $values[3],
        };
    }

    /**
     * CSS padding: "32" → "32px", "16 24" → "16px 24px".
     */
    public static function cssPadding(mixed $padding): string
    {
        $values = self::values($padding);

        return [] === $values ? '0' : implode(' ', array_map(static fn (int $value): string => $value.'px', $values));
    }

    /**
     * A size: 6 → "6px", "50%" or "6px" as it is.
     */
    public static function cssSize(mixed $size): string
    {
        $size = trim((string) $size);

        return 1 === preg_match('/^\d+(?:\.\d+)?$/', $size) ? $size.'px' : $size;
    }

    /**
     * The invisible characters after the preview text, up to 200: mail clients would show the beginning of
     * the e-mail after it. As characters, not entities: 5 times smaller.
     */
    public static function previewPadding(mixed $count): string
    {
        return str_repeat("\u{00A0}\u{200C}\u{200B}\u{200D}\u{FEFF}", max(0, (int) $count));
    }

    /**
     * 33.33333 → "33_3333": up to 4 decimals, "_" for the point (a class name).
     */
    private static function classNumber(float $number): string
    {
        $formatted = rtrim(rtrim(number_format($number, 4, '.', ''), '0'), '.');

        return str_replace('.', '_', $formatted);
    }

    /**
     * @return list<int>
     */
    private static function values(mixed $padding): array
    {
        $padding = trim((string) $padding);
        if ('' === $padding || '0' === $padding) {
            return [];
        }

        return array_map(
            static fn (string $value): int => (int) round((float) preg_replace('/px$/', '', $value)),
            preg_split('/\s+/', $padding) ?: [],
        );
    }
}
