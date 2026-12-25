<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\Box;
use Typefoundry\Letterpress\Rendering\BoxComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;

/**
 * <Container class="sheet">: the centered column of the e-mail.
 *
 * - width: px, 600 by default (--container-email of the theme); a prop, not CSS: Outlook for Windows gets a table of
 *   this width;
 * - the look is CSS, of its class: .sheet { gap: 24px; padding: 32px; background-color: var(--color-surface); }.
 * The columns inside are counted from the width without the padding and the border.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Container')]
final class Container implements BoxComponent
{
    public int|string $width = 0;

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
        $e = $context->e(...);
        $t = $context->theme();

        $width = (int) ($this->width ?: $t->containerWidth);
        $contentWidth = $width - $context->paddingX($this->padding) - Box::borderX($t, $this->border);

        return '<!--[if mso]><table role="presentation" width="'.$e($width).'" align="center" border="0" cellpadding="0" cellspacing="0"><tr><td><![endif]-->'."\n"
            .'<table role="presentation" width="100%" align="center" border="0" cellpadding="0" cellspacing="0" '.Box::outerAttributes($context)->defaults(['class' => 'lp-container', 'style' => 'max-width: '.$width.'px;']).'>'."\n"
            .'    <tr>'."\n"
            .'        <td'.Box::cell($context, $this, ['lp-container-cell']).'>'."\n"
            .'            '.Box::children($context, $this, [RenderContext::CONTENT_WIDTH => $contentWidth]).'        </td>'."\n"
            .'    </tr>'."\n"
            .'</table>'."\n"
            .'<!--[if mso]></td></tr></table><![endif]-->';
    }
}
