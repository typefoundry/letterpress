<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;

/**
 * <NotMso>...</NotMso>: for every client but Outlook for Windows.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'NotMso')]
final class NotMso implements RendersHtml
{
    public function render(RenderContext $context): string
    {
        return '<!--[if !mso]><!-->'.$context->children().'<!--<![endif]-->';
    }
}
