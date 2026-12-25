<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\RawBlocks;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;

/**
 * <Raw>...</Raw>: HTML that goes into the e-mail byte for byte. The CSS is not inlined into it, the
 * minifier does not touch it, the DOM does not "fix" it: a snippet of the ESP, a tracking pixel, an AMP fallback,
 * HTML tested in mail clients as it is. It is in the text version and the checks look at it as at the rest.
 * Twig in it is rendered as everywhere; it is the HTML after that which is kept.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Raw')]
final class Raw implements RendersHtml
{
    public function render(RenderContext $context): string
    {
        return RawBlocks::mark($context->children());
    }
}
