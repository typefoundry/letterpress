<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;

/**
 * <Img src="..." alt="..." width="120" height="40" href="..." fluid />.
 * - width, height: px, attributes too: Outlook takes the size of an image from them, not from CSS; without width the
 *   image fills the box it is in (a column, a section): its width in px, the height in proportion;
 * - alt: the text when images are off; alt="" for a decorative image;
 * - fluid: the full width of the screen on phones;
 * - href: the image is a link;
 * - dark:src: the image in the dark mode (a light logo): the mail clients without it (Gmail, Outlook for Windows)
 *   show src.
 * An image is a block, or a gap appears under it.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Img')]
final class Img implements RendersHtml
{
    /** The address of the image; without it, a warning, not an error */
    public string $src = '';

    public ?string $alt = null;

    public int|string $width = '';

    public int|string $height = '';

    public string $href = '';

    public string $target = '_blank';

    public bool $fluid = false;

    public string $darkSrc = '';

    public function render(RenderContext $context): string
    {
        $e = $context->e(...);
        $a = $context->attributes();

        if ('' === $this->src) {
            $context->warn('<Img> without src', 'Give the absolute address of the image: src="https://...".');
        }
        if (null === $this->alt) {
            $context->warn('<Img src="'.$this->src.'"> without alt', 'Give the text shown when images are off; alt="" for a decorative image.');
        }
        if ('' !== $this->href && '' === trim((string) $this->alt) && null !== $this->alt) {
            $context->warn('<Img src="'.$this->src.'" href="'.$this->href.'"> with alt="": a linked image is never decorative', 'Say where the link goes in alt: a screen reader reads it as the text of the link.');
        }
        // Without width: the width of the box it is in, so an image fills its column in every theme; Outlook gets
        // it in px as every client, and on phones it is fluid, the full width of its box
        $width = $this->width;
        $filling = false;
        if ('' === $width) {
            $boxWidth = $context->inherited(RenderContext::CONTENT_WIDTH);
            if (\is_int($boxWidth) && $boxWidth > 0) {
                $width = $boxWidth;
                $filling = true;
            } else {
                $context->warn('<Img src="'.$this->src.'"> without width', 'Outlook takes the size of an image from its width attribute: give it, px.');
            }
        }
        $imgClass = 'lp-img'.($this->fluid || $filling ? ' lp-img-fluid' : '');
        // max-width in the style="" too: the Gmail app with an account of another service drops <style>, and the image
        // made the e-mail wider than the phone. With a height of its own it would be squeezed there: as it was
        $a = $a->defaults(['style' => trim(($filling ? 'height: auto;' : '').(($this->fluid || $filling) && !$this->height ? ' max-width: 100%;' : '')) ?: null]);
        $size = ($width ? ' width="'.$e(strtr((string) $width, ['px' => ''])).'"' : '')
            .($this->height ? ' height="'.$e(strtr((string) $this->height, ['px' => ''])).'"' : '');
        $alt = $e($this->alt ?? '');
        $image = '<img src="'.$e($this->src).'" alt="'.$alt.'"'.$size.' '.$a->defaults(['class' => $imgClass.($this->darkSrc ? ' lp-light-only' : '')]).'>';
        if ($this->darkSrc) {
            $image .= '<!--[if !mso]><!--><div class="lp-dark-only" style="display: none; max-height: 0; overflow: hidden; mso-hide: all;"><img src="'.$e($this->darkSrc).'" alt="'.$alt.'"'.$size.' '.$a->defaults(['class' => $imgClass]).'></div><!--<![endif]-->';
        }

        return $this->href ? '<a href="'.$e($this->href).'" target="'.$e($this->target).'" class="lp-img-link">'.$image.'</a>' : $image;
    }
}
