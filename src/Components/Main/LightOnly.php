<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;

/**
 * <LightOnly>...</LightOnly>: hidden in the dark mode of the mail client, shown everywhere else,
 * the mail clients without the dark mode of CSS (Gmail, Outlook for Windows) included.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'LightOnly')]
final class LightOnly implements RendersHtml
{
    public function render(RenderContext $context): string
    {
        $a = $context->attributes();

        return '<div '.$a->defaults(['class' => 'lp-light-only']).'>'.$context->children().'</div>'."\n";
    }
}
