<?php

namespace Typefoundry\Letterpress\Rendering;

use Typefoundry\Letterpress\Components\Main;
use Typefoundry\Letterpress\Css\CssClass;
use Typefoundry\Letterpress\Rendering\State\StackContext;
use Typefoundry\Letterpress\Theme\Theme;

/**
 * The gap of a box between the components right inside it: gap of the CSS of its class, mobile:gap-md of Tailwind.
 * Each adapter asks before() for each component it renders: a gap above it unless it is the first one of the box.
 * The gap is a cell of a fixed height, as <Br>: Outlook does not know the margin of a table.
 *
 * - The components of the text (Anchor, a <Code> in a line, Substitution) and of the <head> take no gap;
 * - MobileOnly, DesktopOnly, DarkOnly, LightOnly, Mso, NotMso and Hidden are transparent: the components inside them
 *   are the ones of the box, their gap is shown and hidden with them;
 * - the components inside a component are not in the stack of the box (keepsStack()).
 */
final class Stack
{
    /** The components that take no gap: inline, or not in the body */
    private const NO_GAP = [
        Main\Html::class, Main\Head::class, Main\Body::class, Main\Preview::class, Main\Font::class, Main\Style::class,
        Main\Meta::class, Main\Substitution::class, Main\Anchor::class, Main\Raw::class,
    ];

    /** The components whose content is in the stack of the box around */
    private const TRANSPARENT = [
        Main\MobileOnly::class, Main\DesktopOnly::class, Main\DarkOnly::class, Main\LightOnly::class,
        Main\Mso::class, Main\NotMso::class, Main\Hidden::class,
    ];

    /**
     * The HTML of the gap before a component of a box with a gap: '' for the first one.
     *
     * @param class-string|null $component the class of the component; null for a component of a template alone
     * @param object|null       $rendered  the component, after its render()
     */
    public static function before(?string $component, mixed $stack, ?object $rendered = null): string
    {
        // A <Code> in a line is text, known once it is rendered
        if ($rendered instanceof Main\Code && $rendered->isInline()) {
            return '';
        }
        if (!$stack instanceof StackContext || null === $component
            || \in_array($component, self::NO_GAP, true) || \in_array($component, self::TRANSPARENT, true)) {
            return '';
        }
        if (0 === $stack->count++) {
            return '';
        }

        return self::spacer($stack->gap, $stack->mobileGap);
    }

    /**
     * Whether the content of the component stays in the stack of the box around.
     *
     * @param class-string|null $component
     */
    public static function keepsStack(?string $component): bool
    {
        return null !== $component && \in_array($component, self::TRANSPARENT, true);
    }

    /**
     * The stack of a box: the gap and the mobile gap of its classes; null without
     * a gap.
     */
    public static function of(Theme $theme, mixed $gap, mixed $mobileGap = ''): ?StackContext
    {
        if (null === $gap || '' === $gap || false === $gap) {
            return null;
        }
        $px = static fn (mixed $value): int => (int) strtr($theme->space(\is_scalar($value) ? (string) $value : ''), ['px' => '']);
        // Of gap: 8px 24px: between the lines, the components of a box are one under another
        $mobileGap = Gap::of($mobileGap)[0];
        $mobile = '' === $mobileGap ? null : $px($mobileGap);
        $desktop = $px(Gap::of($gap)[0]);
        if (0 === $desktop && null === $mobile) {
            return null;
        }

        return new StackContext($desktop, $mobile);
    }

    /**
     * A gap of a height: the cell of <Br>, its height on phones by a class of the engine.
     */
    public static function spacer(int $height, ?int $mobileHeight = null, string $class = 'lp-spacer lp-gap'): string
    {
        $class = RenderContext::classes([$class, null !== $mobileHeight && $mobileHeight !== $height ? CssClass::of('mh', (string) $mobileHeight) : '']);

        return '<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" class="'.$class.'">'."\n"
            .'    <tr>'."\n"
            // !important: a rule of the application for the cells of the box (.facts td { line-height }) is not its height
            .'        <td height="'.$height.'" style="height: '.$height.'px !important; line-height: '.$height.'px !important; font-size: 1px !important; mso-line-height-rule: exactly;">&nbsp;</td>'."\n"
            .'    </tr>'."\n"
            .'</table>'."\n";
    }
}
