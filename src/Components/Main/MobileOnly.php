<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;

/**
 * <MobileOnly>...</MobileOnly>: shown on screens up to the mobileBreakpoint of the theme only.
 * Hidden by inline styles (and from Outlook by mso-hide), shown by the @media of the theme: needs <Head>.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'MobileOnly')]
final class MobileOnly implements RendersHtml
{
    public function render(RenderContext $context): string
    {
        $a = $context->attributes();

        return '<!--[if !mso]><!--><div '.$a->defaults(['class' => 'lp-mobile-only', 'style' => 'display: none; max-height: 0; overflow: hidden; mso-hide: all;']).'>'.$context->children().'</div><!--<![endif]-->';
    }
}
