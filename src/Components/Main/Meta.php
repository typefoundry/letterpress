<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;

/**
 * <Meta name="x-campaign" content="welcome" />: a <meta> of your own in the <Head>, with its attributes as they are:
 * name, content, property, http-equiv. The ones every e-mail needs (charset, viewport, the color scheme of the dark
 * mode) are written by <Head> itself.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Meta')]
final class Meta implements RendersHtml
{
    public function render(RenderContext $context): string
    {
        $attributes = $context->attributes();
        if (!$attributes->has('name') && !$attributes->has('property') && !$attributes->has('http-equiv') && !$attributes->has('charset')) {
            $context->warn('<Meta> without name, property or http-equiv', 'Give what it is: <Meta name="x-campaign" content="welcome" />.');
        }

        return '<meta '.$attributes.'>';
    }
}
