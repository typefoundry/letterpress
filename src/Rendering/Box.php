<?php

namespace Typefoundry\Letterpress\Rendering;

use Typefoundry\Letterpress\Css\CssClass;
use Typefoundry\Letterpress\Theme\Theme;

/**
 * The visible cell of a box component (Container, Section, Column, Background): the same props, the same
 * HTML everywhere.
 *
 * - padding="32", "16 32", "md"; mobile:padding;
 * - background, dark:background: a token of the theme or a hex color; bgcolor too, for Outlook;
 * - color, dark:color: of the text inside, the Text, H1…H6 and List items take it;
 * - border: "primary", "2 dashed border", "#e4e4e7", or true (1px of the border token); dark:border: its color;
 * - radius: px, a token of the spacing, or "full";
 * - align, mobile:align: of the text and the inline content; valign: top | middle | bottom.
 *
 * The class and style attributes of the tag go on this cell: the box is the cell, not the table around it.
 */
final class Box
{
    /** The props a box component may have, as the PHP properties of its class */
    public const PROPS = ['padding', 'mobilePadding', 'background', 'darkBackground', 'color', 'darkColor', 'border', 'darkBorder', 'radius', 'align', 'mobileAlign', 'valign'];

    /**
     * The attributes of the cell: ' class="..." style="..." bgcolor="..." align="..." valign="..."'.
     *
     * @param list<string> $classes the classes of the component: lp-section-cell
     * @param string       $css     declarations before the ones of the props: "height: 300px;"
     * @param bool         $padding false when the component puts the padding elsewhere (Background: on its content)
     */
    public static function cell(RenderContext $context, object $box, array $classes = [], string $css = '', bool $padding = true): string
    {
        $e = $context->e(...);
        $t = $context->theme();
        $a = $context->attributes();
        $p = self::props($box);

        $style = [];
        if ('' !== trim($css)) {
            $style[] = trim($css);
        }
        if ($padding && self::filled($p['padding'])) {
            $style[] = 'padding: '.$context->cssPadding($p['padding']).';';
        } elseif (!$padding) {
            // The padding is elsewhere: a class with a padding (.cover { padding: 32px }) is its padding there, the
            // inliner must not give it to the cell too; an inline style wins over the rule of a class
            $style[] = 'padding: 0;';
        }
        if ($padding && self::filled($p['mobilePadding'])) {
            $classes[] = $context->mobilePaddingClass($p['mobilePadding']);
        }

        $background = self::filled($p['background']) ? $t->color((string) $p['background']) : '';
        if ('' !== $background) {
            $style[] = 'background-color: '.$background.';';
            $classes[] = $t->colorClass('bg', (string) $p['background']);
        }
        $classes[] = self::darkClass('bg', $t, $p['darkBackground']);

        if (self::filled($p['color'])) {
            $style[] = 'color: '.$t->color((string) $p['color']).';';
            $classes[] = $t->colorClass('color', (string) $p['color']);
        }
        $classes[] = self::darkClass('color', $t, $p['darkColor']);

        $border = self::border($t, $p['border']);
        if (null !== $border) {
            $style[] = 'border: '.$border['width'].'px '.$border['style'].' '.$border['color'].';';
            $classes[] = $border['token'] ? $t->colorClass('border', $border['token']) : '';
        }
        $classes[] = self::darkClass('border', $t, $p['darkBorder']);

        $radius = self::radius($t, $p['radius']);
        if ('' !== $radius) {
            $style[] = 'border-radius: '.$radius.';';
        }

        if (self::filled($p['align'])) {
            $style[] = 'text-align: '.$p['align'].';';
        }
        $classes[] = self::mobileAlignClass($p['mobileAlign']);
        if (self::filled($p['valign'])) {
            $style[] = 'vertical-align: '.$p['valign'].';';
        }

        // The class and style of the tag, last: they win over the props
        $classes[] = (string) $a->get('class', '');
        if ('' !== trim((string) $a->get('style', ''))) {
            $style[] = trim((string) $a->get('style', ''));
        }

        return ' class="'.$e(RenderContext::classes($classes)).'"'
            .('' !== $background ? ' bgcolor="'.$e($background).'"' : '')
            .(self::filled($p['align']) ? ' align="'.$e($p['align']).'"' : '')
            .(self::filled($p['valign']) ? ' valign="'.$e($p['valign']).'"' : '')
            .([] !== $style ? ' style="'.$e(implode(' ', $style)).'"' : '');
    }

    /**
     * The attributes of the tag that are not of the cell: id, data-*, on the table around it.
     */
    public static function outerAttributes(RenderContext $context): \Typefoundry\Letterpress\Component\ComponentAttributes
    {
        return $context->attributes()->without('class', 'style');
    }

    /**
     * The width of the border on the left and on the right together, px: the content width of a box without it.
     */
    public static function borderX(Theme $theme, mixed $border): int
    {
        $parsed = self::border($theme, $border);

        return null === $parsed ? 0 : 2 * $parsed['width'];
    }

    /**
     * The content of the box: its color of the text goes to the Text, H1…H6 and list items inside, its alignment
     * to a Button inside.
     *
     * @param array<string, mixed> $layout
     */
    public static function children(RenderContext $context, object $box, array $layout = []): string
    {
        $props = self::props($box);
        // The texts inside take the color of the box, its dark one too (a dark color alone as well)
        if (self::filled($props['color']) || self::filled($props['darkColor'] ?? null)) {
            // A dark color alone keeps the light one of the box around
            $outer = $context->inherited(RenderContext::COLOR);
            $layout[RenderContext::COLOR] = [
                'color' => self::filled($props['color']) ? (string) $props['color'] : (\is_array($outer) ? (string) $outer['color'] : ''),
                'dark' => self::darkColorOfTexts($context->theme(), $props),
            ];
        }

        // A Button inside without an align of its own is placed as the content of the box
        if (self::filled($props['align'] ?? null)) {
            $layout[RenderContext::ALIGN] = (string) $props['align'];
        }

        // A box with a gap: between the components right inside it (Stack)
        $stack = property_exists($box, 'gap') && !$box instanceof \Typefoundry\Letterpress\Components\Main\Grid && !$box instanceof \Typefoundry\Letterpress\Components\Main\Row
            ? Stack::of($context->theme(), $box->gap, property_exists($box, 'mobileGap') ? $box->mobileGap : '')
            : null;
        if (null !== $stack) {
            $layout[RenderContext::STACK] = $stack;
        }

        return $context->children($layout);
    }

    /**
     * The dark color of the texts of a box: its own one. A box that keeps its light background in the dark mode keeps
     * the color of its texts too: the light text of the dark mode of the theme could not be read on it.
     *
     * @param array<string, mixed> $props
     */
    private static function darkColorOfTexts(Theme $theme, array $props): string
    {
        if (self::filled($props['darkColor'] ?? null)) {
            return (string) $props['darkColor'];
        }
        $stays = static fn (mixed $color): bool => self::filled($color) && '' === $theme->colorClass('color', (string) $color);

        return $theme->hasDarkMode() && $stays($props['color']) && $stays($props['background'] ?? null) && !self::filled($props['darkBackground'] ?? null)
            ? (string) $props['color']
            : '';
    }

    /**
     * The color of a text component: its own, or the one of the box around; the style and the classes.
     *
     * @return array{style: string, class: string}
     */
    public static function text(RenderContext $context, string $color, string $darkColor, string $align = '', string $mobileAlign = ''): array
    {
        $t = $context->theme();
        $class = (string) $context->attributes()->get('class', '');
        $inherited = $context->inherited(RenderContext::COLOR);
        // A color class of a CSS framework on the tag wins over the color of the box around (by its CSS: text-white/80)
        if ('' === $color && \is_array($inherited) && !$context->classGivesColor($class)) {
            $color = $inherited['color'];
            $darkColor = '' !== $darkColor ? $darkColor : $inherited['dark'];
        }

        $style = '';
        $classes = [];
        if ('' !== $color) {
            $style .= 'color: '.$t->color($color).';';
            $classes[] = $t->colorClass('color', $color);
        }
        $classes[] = self::darkClass('color', $t, $darkColor);
        if ('' !== $align) {
            $style .= ' text-align: '.$align.';';
        }
        $classes[] = self::mobileAlignClass($mobileAlign);

        return ['style' => trim($style), 'class' => RenderContext::classes($classes)];
    }

    /**
     * border="primary", "2 dashed border", "#ccc", true → width, style, color (hex), token; null without a border.
     *
     * @return array{width: int, style: string, color: string, token: string}|null
     */
    public static function border(Theme $theme, mixed $border): ?array
    {
        if (null === $border || false === $border || '' === $border || '0' === $border || 0 === $border || 'none' === $border) {
            return null;
        }
        $width = 1;
        $style = 'solid';
        $token = 'border';
        if (true !== $border) {
            foreach (preg_split('/\s+/', trim((string) $border)) ?: [] as $part) {
                if (1 === preg_match('/^(\d+)(?:px)?$/', $part, $m)) {
                    $width = (int) $m[1];
                } elseif (\in_array($part, ['solid', 'dashed', 'dotted', 'double'], true)) {
                    $style = $part;
                } elseif ('' !== $part) {
                    $token = $part;
                }
            }
        }

        if (0 === $width) {
            return null;
        }

        return [
            'width' => $width,
            'style' => $style,
            'color' => $theme->color($token),
            'token' => isset($theme->colors[$token]) ? $token : '',
        ];
    }

    /**
     * radius="12", "12px", "md", "full" → "12px"; '' without one.
     */
    public static function radius(Theme $theme, mixed $radius): string
    {
        if (!self::filled($radius) || '0' === (string) $radius) {
            return '';
        }
        // One to four corners, as CSS: "16 16 0 0" → top-left, top-right, bottom-right, bottom-left
        $corners = array_map(
            static fn (string $corner): string => 'full' === $corner ? '9999px' : Sizes::cssSize(Sizes::toPx($corner, 0, $theme->fontSize)),
            \array_slice(preg_split('/\s+/', trim($theme->space($radius))) ?: [], 0, 4),
        );

        return [] === array_filter($corners, static fn (string $corner): bool => '0px' !== $corner) ? '' : implode(' ', $corners);
    }

    /**
     * dark:background="#000", dark:color="soft" → "lp-dbg-000000": the color of the property in the dark mode
     * of the mail client, by ResponsiveCssProvider.
     *
     * @param 'bg'|'color'|'border' $property
     */
    public static function darkClass(string $property, Theme $theme, mixed $value): string
    {
        if (!self::filled($value)) {
            return '';
        }
        $color = strtolower(ltrim($theme->darkColors[(string) $value] ?? $theme->color((string) $value), '#'));
        if (1 !== preg_match('/^(?:[0-9a-f]{3}|[0-9a-f]{6})$/', $color)) {
            return '';
        }

        return CssClass::of(['bg' => 'dbg', 'color' => 'dc', 'border' => 'dbc'][$property], $color);
    }

    /**
     * mobile:align="center" → "lp-ma-center", by ResponsiveCssProvider.
     */
    public static function mobileAlignClass(mixed $align): string
    {
        return \in_array($align, ['left', 'center', 'right'], true) ? CssClass::of('ma', $align) : '';
    }

    /**
     * @return array<string, mixed>
     */
    private static function props(object $box): array
    {
        $props = [];
        foreach (self::PROPS as $name) {
            $props[$name] = property_exists($box, $name) ? $box->{$name} : null;
        }

        return $props;
    }

    private static function filled(mixed $value): bool
    {
        return null !== $value && '' !== $value && false !== $value && 0 !== $value;
    }
}
