<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;
use Typefoundry\Letterpress\Rendering\Sizes;

/**
 * <Preview>The text next to the subject</Preview>, the first thing inside <Body>.
 * Up to 200 characters; the rest is filled with invisible characters, or mail clients would show the beginning
 * of the e-mail text after it. The styles are inline: it must be hidden even without the stylesheet.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Preview')]
final class Preview implements RendersHtml
{
    public function render(RenderContext $context): string
    {
        $a = $context->attributes();

        // Already escaped: the content without tags
        $text = mb_substr(trim(strtr(strip_tags($context->children()), ["\n" => ' '])), 0, 200);
        $length = mb_strlen($text);

        return '<div class="lp-preview" style="display: none; overflow: hidden; line-height: 1px; opacity: 0; max-height: 0; max-width: 0;" data-skip-in-text="true" '.$a.'>'
            .$text
            .($length < 200 ? '<div>'.Sizes::previewPadding(200 - $length).'</div>' : '')
            .'</div>';
    }
}
