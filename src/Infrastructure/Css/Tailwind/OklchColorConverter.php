<?php

namespace Typefoundry\Letterpress\Infrastructure\Css\Tailwind;

/**
 * oklch() / oklab() of Tailwind 4 → #rrggbb: mail clients do not support the OKLab color spaces.
 * Colors out of the sRGB gamut are clipped.
 */
final class OklchColorConverter
{
    private const COLOR_PATTERN = '/\b(oklch|oklab)\(\s*([^()]*)\)/i';

    /**
     * Replaces the oklch() and oklab() colors in a CSS value.
     */
    public static function convertValue(string $value): string
    {
        return (string) preg_replace_callback(
            self::COLOR_PATTERN,
            static fn (array $m): string => self::toHex(strtolower($m[1]), $m[2]) ?? $m[0],
            $value,
        );
    }

    /**
     * @param string $arguments "62.3% .214 259.815 / 50%"
     *
     * @return string|null null: the arguments are not plain numbers (calc(), var())
     */
    public static function toHex(string $space, string $arguments): ?string
    {
        $parts = preg_split('/\s*\/\s*/', trim($arguments), 2) ?: [];
        $channels = preg_split('/\s+/', trim($parts[0] ?? '')) ?: [];
        if (3 !== \count($channels)) {
            return null;
        }

        $lightness = self::number($channels[0], 1.0);
        if (null === $lightness) {
            return null;
        }

        if ('oklch' === $space) {
            // 100% chroma is 0.4
            $chroma = self::number($channels[1], 0.4);
            $hue = 'none' === $channels[2] ? 0.0 : self::number(preg_replace('/deg$/', '', $channels[2]) ?? '', 360.0);
            if (null === $chroma || null === $hue) {
                return null;
            }
            $a = $chroma * cos(deg2rad($hue));
            $b = $chroma * sin(deg2rad($hue));
        } else {
            // 100% of a and b is 0.4
            $a = self::number($channels[1], 0.4);
            $b = self::number($channels[2], 0.4);
            if (null === $a || null === $b) {
                return null;
            }
        }

        $alpha = isset($parts[1]) ? self::number($parts[1], 1.0) : 1.0;
        if (null === $alpha) {
            return null;
        }

        [$red, $green, $blue] = self::oklabToSrgb($lightness, $a, $b);
        $hex = \sprintf('#%02x%02x%02x', $red, $green, $blue);

        return $alpha >= 1.0 ? $hex : $hex.\sprintf('%02x', (int) round(max(0.0, $alpha) * 255));
    }

    /**
     * @return array{int, int, int}
     */
    private static function oklabToSrgb(float $lightness, float $a, float $b): array
    {
        $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        $linear = [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ];

        return array_map(static function (float $channel): int {
            $channel = $channel <= 0.0031308 ? 12.92 * $channel : 1.055 * ($channel ** (1 / 2.4)) - 0.055;

            return (int) round(min(1.0, max(0.0, $channel)) * 255);
        }, $linear);
    }

    /**
     * @param float $percentBase what 100% is
     */
    private static function number(string $value, float $percentBase): ?float
    {
        if ('none' === $value) {
            return 0.0;
        }
        if (1 !== preg_match('/^(-?(?:\d+\.?\d*|\.\d+))(%?)$/', $value, $m)) {
            return null;
        }

        return '%' === $m[2] ? (float) $m[1] / 100 * $percentBase : (float) $m[1];
    }
}
