<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\Box;
use Typefoundry\Letterpress\Rendering\BoxComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\SizedComponent;
use Typefoundry\Letterpress\Rendering\Stack;

/**
 * <Section class="card">: a full-width block: a card, a band of color, a footer.
 *
 * Its look is CSS, of its class: .card { gap: 16px; padding: 24px; background-color: var(--color-surface); }. The columns
 * inside are counted from the width without the padding and the border. An empty one with a height is a space.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Section')]
final class Section implements BoxComponent, SizedComponent
{
    /** height of the CSS of its class: of an empty section (a gap of its own, a bar of a chart), the least one of a full one */
    public int|string $height = '';

    /** The height on phones */
    public int|string $mobileHeight = '';

    public static function sizeProps(): array
    {
        return ['height', 'mobileHeight'];
    }

    /** Between the components right inside it: gap of the CSS of its class, gap: 16px; */
    public int|string $gap = '';

    /** The gap on phones */
    public int|string $mobileGap = '';

    public int|string $padding = 0;

    public int|string $mobilePadding = '';

    public string $background = '';

    public string $darkBackground = '';

    public string $color = '';

    public string $darkColor = '';

    public bool|string $border = '';

    public string $darkBorder = '';

    public int|string $radius = '';

    public string $align = '';

    public string $mobileAlign = '';

    public string $valign = '';

    public function render(RenderContext $context): string
    {
        $t = $context->theme();
        $contentWidth = ($context->inherited(RenderContext::CONTENT_WIDTH) ?? $t->containerWidth)
            - $context->paddingX($this->padding) - Box::borderX($t, $this->border);

        $height = '' === $this->height ? 0 : (int) strtr($t->space($this->height), ['px' => '']);
        $mobileHeight = '' === $this->mobileHeight ? null : (int) strtr($t->space($this->mobileHeight), ['px' => '']);
        $content = Box::children($context, $this, [RenderContext::CONTENT_WIDTH => $contentWidth]);
        // Empty: a cell of that height, as Outlook does not make an empty cell lower than a line of text
        if ($height > 0 && '' === trim($content)) {
            $content = Stack::spacer($height, $mobileHeight, 'lp-spacer');
        }

        return '<table role="presentation" width="100%" align="center" border="0" cellpadding="0" cellspacing="0" '.Box::outerAttributes($context)->defaults(['class' => 'lp-section']).'>'."\n"
            .'    <tr>'."\n"
            .'        <td'.($height > 0 && !str_contains($content, 'lp-spacer') ? ' height="'.$height.'"' : '').Box::cell($context, $this, ['lp-section-cell']).'>'."\n"
            .'            '.$content.'        </td>'."\n"
            .'    </tr>'."\n"
            .'</table>';
    }
}
