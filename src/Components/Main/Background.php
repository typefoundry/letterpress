<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Css\CssClass;
use Typefoundry\Letterpress\Rendering\Box;
use Typefoundry\Letterpress\Rendering\BoxComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\SizedComponent;
use Typefoundry\Letterpress\Rendering\Stack;

/**
 * <Background image="https://.../photo.jpg" class="hero">: an image under the content, as tall as the content.
 *
 * Outlook for Windows does not show the background images of HTML: it gets the same image as VML (v:rect, v:fill) that
 * grows with the text (mso-fit-shape-to-text).
 * - size: cover | contain | auto; position: as background-position, "center", "top"; repeat: a pattern;
 * - the look is CSS, of its class: .hero { height: 320px; padding: 40px; vertical-align: middle; text-align: center; };
 * - background-color: the color under the image and when images are off, make the text readable over it;
 * - height: a minimum height, px (Outlook takes it as the height).
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Background')]
final class Background implements BoxComponent, SizedComponent
{
    /** The URL of the image */
    public string $image;

    /** cover | contain | auto */
    public string $size = 'cover';

    /** As background-position: "center", "top", "left top" */
    public string $position = 'center';

    /** The image repeated: a pattern */
    public bool $repeat = false;

    /** A minimum height, px; 0: by the content */
    public int|string $height = 0;

    /** The minimum height on phones, px */
    public int|string $mobileHeight = '';

    /** Between the components right inside it: gap of the CSS of its class, gap: 16px; */
    public int|string $gap = '';

    /** The gap on phones */
    public int|string $mobileGap = '';

    public int|string $padding = 0;

    public int|string $mobilePadding = '';

    /** Under the image and when images are off: a color or a token of the theme */
    public string $background = 'secondary';

    public string $darkBackground = '';

    public string $color = '';

    public string $darkColor = '';

    public bool|string $border = '';

    public string $darkBorder = '';

    public int|string $radius = '';

    public string $align = '';

    public string $mobileAlign = '';

    public string $valign = 'top';

    public static function sizeProps(): array
    {
        return ['height', 'mobileHeight'];
    }

    public function render(RenderContext $context): string
    {
        $e = $context->e(...);
        $t = $context->theme();
        $width = $context->contentWidth();
        $color = $t->color($this->background);
        $height = (int) strtr((string) $this->height, ['px' => '']);
        $mobileHeight = (int) strtr((string) $this->mobileHeight, ['px' => '']);
        // Not background: …, in one: the reading pane of the new Outlook drops it, and the attribute alone shows a corner
        $css = 'background-color: '.$color.'; background-image: url(\''.$this->image.'\'); background-repeat: '.($this->repeat ? 'repeat' : 'no-repeat')
            .'; background-position: '.$this->position.';'.($this->repeat ? '' : ' background-size: '.$this->size.';');
        // VML: frame stretches the image, aspect keeps its proportions; tile repeats it
        $fill = $this->repeat
            ? 'type="tile"'
            : 'type="frame"'.('auto' === $this->size ? '' : ' aspect="'.('contain' === $this->size ? 'atmost' : 'atleast').'"').' position="0,0" origin="0,0"';
        $content = Box::children($context, $this, [RenderContext::CONTENT_WIDTH => $width - $context->paddingX($this->padding) - Box::borderX($t, $this->border), RenderContext::IN_VML => true]);
        // <Background class="h-[6px]" />: a stripe of the image; a cell of that height, as an empty one is not in Outlook
        if ('' === trim($content) && $height > 0) {
            $content = Stack::spacer($height, $mobileHeight ?: null, 'lp-spacer');
        }

        // Word knows no padding of a <div>: a cell has it there, and the place of the content by the height
        $padding = $this->padding ? $e($context->cssPadding($this->padding)) : '0';
        $cell = '<table role="presentation" width="'.$e($width).'"'.($height ? ' height="'.$height.'"' : '').' border="0" cellpadding="0" cellspacing="0"><tr><td'
            .($this->align ? ' align="'.$e($this->align).'"' : '').' valign="'.$e($this->valign ?: 'top').'" style="padding: '.$padding.';">';

        return '<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" '.Box::outerAttributes($context)->defaults(['class' => 'lp-background']).'>'."\n"
            .'    <tr>'."\n"
            .'        <td background="'.$e($this->image).'"'.($height ? ' height="'.$height.'"' : '').Box::cell(
                $context,
                $this,
                ['lp-background-cell', $mobileHeight ? CssClass::of('mbh', (string) $mobileHeight) : ''],
                $css.($height ? ' height: '.$height.'px;' : ''),
                padding: false,
            ).'>'."\n"
            .'            <!--[if gte mso 9]><v:rect xmlns:v="urn:schemas-microsoft-com:vml" fill="true" stroke="false" style="width: '.$e($width).'px;'.($height ? ' height: '.$height.'px;' : '').'"><v:fill '.$fill.' src="'.$e($this->image).'" color="'.$e($color).'" /><v:textbox inset="0,0,0,0"'.($height ? '' : ' style="mso-fit-shape-to-text: true;"').'>'.$cell.'<![endif]-->'."\n"
            .'            <div class="'.$e(RenderContext::classes(['lp-background-content', $context->mobilePaddingClass($this->mobilePadding)])).'"'.($this->padding || $this->align ? ' style="'.($this->padding ? 'padding: '.$padding.'; mso-padding-alt: 0;' : '').($this->align ? ' text-align: '.$e($this->align).';' : '').'"' : '').'>'."\n"
            .'                '.$content.'            </div>'."\n"
            .'            <!--[if gte mso 9]></td></tr></table></v:textbox></v:rect><![endif]-->'."\n"
            .'        </td>'."\n"
            .'    </tr>'."\n"
            .'</table>';
    }
}
