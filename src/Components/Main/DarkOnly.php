<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;

/**
 * <DarkOnly>...</DarkOnly>: shown in the dark mode of the mail client only (a light logo, a note).
 *
 * The mail clients without the dark mode of CSS (Gmail, Outlook for Windows) never show it: put the same into
 * <LightOnly> for them.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'DarkOnly')]
final class DarkOnly implements RendersHtml
{
    public function render(RenderContext $context): string
    {
        $a = $context->attributes();

        return '<!--[if !mso]><!--><div '.$a->defaults(['class' => 'lp-dark-only', 'style' => 'display: none; max-height: 0; overflow: hidden; mso-hide: all;']).'>'.$context->children().'</div><!--<![endif]-->'."\n";
    }
}
