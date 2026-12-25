<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;

/**
 * <Hidden>...</Hidden>: in the HTML, shown by no mail client, Outlook too: a text for the search of the
 * mailbox, a marker for the tests, content shown by your own CSS (the class of the root). Not in the text version.
 * display: none alone is not enough: Gmail and Yahoo keep it in some cases, Outlook needs mso-hide.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Hidden')]
final class Hidden implements RendersHtml
{
    public function render(RenderContext $context): string
    {
        $a = $context->attributes();

        return '<!--[if !mso]><!--><div '.$a->defaults([
            'class' => 'lp-hidden',
            'style' => 'display: none; max-height: 0; max-width: 0; overflow: hidden; opacity: 0; font-size: 1px; line-height: 1px; mso-hide: all;',
            'aria-hidden' => 'true',
        ]).'>'.$context->children().'</div><!--<![endif]-->';
    }
}
