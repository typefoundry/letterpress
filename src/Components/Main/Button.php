<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\Box;
use Typefoundry\Letterpress\Rendering\BoxComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\Sizes;
use Typefoundry\Letterpress\Theme\Theme;

/**
 * <Button href="..." class="cta">: a link that looks like a button in every mail client.
 *
 * Its look is CSS, of its class: .cta { padding: 14px 28px; background-color: #15803d; color: #fff; border-radius: 8px; }.
 * Without a class, the primary color, the padding and the radius of the theme.
 * - width: px, or "full" for the whole width;
 * - text-align of its class: its place in the box around;
 * - bulletproof: Outlook for Windows gets the button as VML (v:roundrect): its rounded corners, its border and the
 *   whole of it clickable, which the HTML button does not have there. VML has a fixed size: the width is the one
 *   given, the whole width for "full", or counted from the text; the height from the font size and the padding.
 * The text styles of its class (font-weight, letter-spacing) go to the link.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Button')]
final class Button implements BoxComponent
{
    /** The link of the button; without it, a warning, not an error */
    public string $href = '';

    public string $target = '_blank';

    /** px, or "full": the whole width */
    public int|string $width = '';

    public int|string $padding = '';

    /** On phones: of the @media (max-width) of a class */
    public int|string $mobilePadding = '';

    public string $background = 'primary';

    public string $darkBackground = '';

    public string $color = 'on-primary';

    public string $darkColor = '';

    public bool|string $border = '';

    public string $darkBorder = '';

    public int|string $radius = '';

    /** left | center | right; by default the alignment of the box around, left without one */
    public string $align = '';

    /** Outlook for Windows gets a VML button: rounded, bordered, clickable as a whole */
    public bool $bulletproof = false;

    public function render(RenderContext $context): string
    {
        $e = $context->e(...);
        $a = $context->attributes();
        $t = $context->theme();

        if ('' === $this->href) {
            $context->warn('<Button> without href', 'Give the link: href="https://..." or href="[[Url]]".');
        }
        $inherited = $context->inherited(RenderContext::ALIGN);
        if ('' === $this->align) {
            $this->align = \in_array($inherited, ['center', 'right'], true) ? $inherited : 'left';
        }
        $background = $t->color($this->background);
        $color = $t->color($this->color);
        $padding = '' !== $this->padding && 0 !== $this->padding ? $context->cssPadding($this->padding) : $t->buttonPadding;
        $radius = Box::radius($t, '' === $this->radius ? $t->radius : $this->radius) ?: '0';
        $border = Box::border($t, $this->border);
        $borderCss = null !== $border ? ' border: '.$border['width'].'px '.$border['style'].' '.$border['color'].';' : '';
        $full = 'full' === $this->width;
        $width = $full || '' === $this->width ? '' : (string) (int) strtr((string) $this->width, ['px' => '']);

        $cellClasses = RenderContext::classes([
            'lp-button-cell',
            $t->colorClass('bg', $this->background),
            Box::darkClass('bg', $t, $this->darkBackground),
            null !== $border && $border['token'] ? $t->colorClass('border', $border['token']) : '',
            Box::darkClass('border', $t, $this->darkBorder),
        ]);
        $linkClasses = RenderContext::classes(['lp-button', $t->colorClass('color', $this->color), Box::darkClass('color', $t, $this->darkColor), $context->mobilePaddingClass($this->mobilePadding), (string) $a->get('class', '')]);

        // Once: the HTML button and the VML one have the same text
        $content = $context->children();
        $block = $full || '' !== $width;
        // The sides of a link that is a block are on the text in it: a message forwarded in the new Outlook has the ones of
        // the link on a box around it too, the text went to a second line. Not with a padding of the style or of a phone
        // class: that one is of the link, the two would add up.
        $sides = $block && !str_contains((string) $a->get('style', ''), 'padding') && '' === (string) $this->mobilePadding
            ? self::sides($padding) : null;
        $linkPadding = null === $sides ? $padding : $sides[0].' 0 '.$sides[2].' 0';
        $label = null === $sides || ('0' === $sides[1] && '0' === $sides[3]) ? $content
            : '<span style="display: inline-block; padding: 0 '.$e($sides[1]).' 0 '.$e($sides[3]).';">'.$content.'</span>';
        // align="left" of a table is a float: it takes no height in the box around (its bottom padding was lost) and the
        // text after it goes beside it. In its place by the margins; the attribute is for Outlook for Windows (Word).
        // On the left of a box that is on the left no attribute: a message forwarded in the new Outlook loses float: none
        $alignAttribute = 'left' === $this->align && !\in_array($inherited, ['center', 'right'], true) ? '' : ' align="'.$e($this->align).'"';
        $place = $full ? '' : match ($this->align) {
            'left' => ' style="'.('' === $alignAttribute ? '' : 'float: none; ').'margin: 0 auto 0 0;"',
            'right' => ' style="float: none; margin: 0 0 0 auto;"',
            default => '',
        };
        $html = '<table role="presentation" border="0" cellpadding="0" cellspacing="0"'.$alignAttribute.($full ? ' width="100%"' : ('' !== $width ? ' width="'.$e($width).'"' : '')).' class="lp-button-table"'.$place.'>'."\n"
            .'    <tr>'."\n"
            .'        <td align="center" bgcolor="'.$e($background).'" class="'.$e($cellClasses).'" style="background-color: '.$e($background).'; border-radius: '.$e($radius).'; mso-padding-alt: '.$e($padding).';'.$e($borderCss).'">'."\n"
            .'            <a href="'.$e($this->href).'" target="'.$e($this->target).'" '.$a->without('class')->defaults([
                'class' => $linkClasses,
                // The background is of the cell: a message forwarded in the new Outlook has the one of the link on a line
                // around it too, a stripe on the sides of a round button
                'style' => 'color: '.$color.'; background-color: transparent; padding: '.$linkPadding.'; border-radius: '.$radius.';'
                    // The border is of the cell: the one of the class on the link too is a second line, a higher button
                    .(null !== $border ? ' border: 0;' : '').($block ? ' display: block;' : ''),
            ]).'>'.$label.'</a>'."\n"
            .'        </td>'."\n"
            .'    </tr>'."\n"
            .'</table>';

        // In a <Background> the HTML one too: Word shows no VML inside VML, the button would not be there
        if (!$this->bulletproof || true === $context->inherited(RenderContext::IN_VML)) {
            return $html;
        }

        // Outlook: the VML button; the others: the HTML one
        return $this->vml($context, $content, $background, $color, $padding, $border, $full, $width)."\n"
            .'<!--[if !mso]><!-->'.$html.'<!--<![endif]-->';
    }

    /**
     * The four sides of a CSS padding; null if it is not made of plain values (calc()).
     *
     * @return array{string, string, string, string}|null
     */
    private static function sides(string $padding): ?array
    {
        $sides = preg_split('/\s+/', trim($padding)) ?: [];
        if (str_contains($padding, '(') || \count($sides) > 4 || '' === $sides[0]) {
            return null;
        }
        $right = $sides[1] ?? $sides[0];

        return [$sides[0], $right, $sides[2] ?? $sides[0], $sides[3] ?? $right];
    }

    /**
     * <v:roundrect> of Outlook for Windows: a fixed size, the radius as a share of the shorter side (arcsize), the
     * text centered in it, the link on all of it.
     *
     * @param array{width: int, style: string, color: string, token: string}|null $border
     */
    private function vml(RenderContext $context, string $content, string $background, string $color, string $padding, ?array $border, bool $full, string $width): string
    {
        $e = $context->e(...);
        $t = $context->theme();

        $sides = array_map('intval', explode(' ', Sizes::toPx(strtr($padding, ['px' => '']), $context->contentWidth(), $t->fontSize)));
        $sides = match (\count($sides)) {
            1 => [$sides[0], $sides[0], $sides[0], $sides[0]],
            2, 3 => [$sides[0], $sides[1], $sides[2] ?? $sides[0], $sides[1]],
            default => $sides,
        };
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($content), \ENT_QUOTES | \ENT_HTML5, 'UTF-8')));
        // The stroke is on the edge of the shape, a half of it outside: with it the button is as large as the HTML one
        $line = $border['width'] ?? 0;
        $height = $sides[0] + $sides[2] + (int) round($t->fontSize * 1.2) + $line;
        $vmlWidth = match (true) {
            $full => $context->contentWidth() - $line,
            '' !== $width => (int) $width - $line,
            // A bold letter is about 0.6 of the font size: the text and the padding, rounded up
            default => (int) ceil(mb_strlen($text) * $t->fontSize * 0.62) + $sides[1] + $sides[3] + $line,
        };
        $radius = (int) (Box::radius($t, '' === $this->radius ? $t->radius : $this->radius) ?: '0');
        $arcsize = min(50, (int) round($radius / max(1, min($vmlWidth, $height)) * 100));
        $stroke = null !== $border
            ? 'strokecolor="'.$e($border['color']).'" strokeweight="'.$border['width'].'px"'
            : 'stroke="f"';
        $first = trim(explode(',', $t->fontFamily)[0], " \"'");
        // A web font by its font of Windows: no mso-font-alt inside a shape
        $font = [] !== array_filter($t->fonts, static fn (array $font): bool => $first === $font['family']) ? Theme::windowsFont($first, $t->fontFamily) : $first;

        return '<!--[if mso]>'
            .'<table role="presentation" border="0" cellpadding="0" cellspacing="0" align="'.$e($this->align).'"><tr><td>'
            .'<v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="'.$e($this->href).'"'
            .' style="height:'.$height.'px;v-text-anchor:middle;width:'.$vmlWidth.'px;" arcsize="'.$arcsize.'%" '.$stroke.' fillcolor="'.$e($background).'">'
            .'<w:anchorlock/>'
            .'<center style="color:'.$e($color).';font-family:'.$e($font).',sans-serif;font-size:'.$t->fontSize.'px;font-weight:bold;">'.$e($text).'</center>'
            .'</v:roundrect>'
            .'</td></tr></table>'
            .'<![endif]-->';
    }
}
