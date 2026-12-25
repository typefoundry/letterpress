<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;

/**
 * <DesktopOnly>...</DesktopOnly>: hidden on screens up to the mobileBreakpoint of the theme
 * by the @media of the theme (needs <Head>); shown everywhere else, Outlook included.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'DesktopOnly')]
final class DesktopOnly implements RendersHtml
{
    public function render(RenderContext $context): string
    {
        $a = $context->attributes();

        return '<div '.$a->defaults(['class' => 'lp-desktop-only']).'>'.$context->children().'</div>';
    }
}
