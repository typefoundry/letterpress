<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;

/**
 * <Mso>...</Mso>: only for Outlook for Windows (<!--[if mso]>). The CSS of the classes inside works as everywhere;
 * the version for the other clients goes into <NotMso>.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Mso')]
final class Mso implements RendersHtml
{
    /** The content until the CSS is inlined: an element, then the conditional comment of Outlook (CssInliner) */
    public const OPEN = '<lp-mso>';
    public const CLOSE = '</lp-mso>';

    public function render(RenderContext $context): string
    {
        // An element until the CSS is inlined, so that its content gets the CSS too: CssInliner makes it the
        // conditional comment of Outlook then
        return self::OPEN.$context->children().self::CLOSE;
    }
}
