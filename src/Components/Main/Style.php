<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;

/**
 * The CSS of this e-mail, in its <Head>:
 *
 *     <Head>
 *         <Style href="emails/css/welcome.css" />          a file, found as the templates are
 *         <Style>.note { padding: 12px; }</Style>          the CSS written here
 *     </Head>
 *
 * It works as the CSS of the theme does, for this one e-mail: its rules are inlined, its @media stay
 * in <head>, its classes on a box are the props of the box (CssClassProps). The same file twice is added once.
 * The classes of a box are read when the box is built: the <Head> comes before the <Body>, so they are known there.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Style')]
final class Style implements RendersHtml
{
    /** A file of CSS; without it, the CSS between the tags */
    public string $href = '';

    public function render(RenderContext $context): string
    {
        $stylesheets = $context->stylesheets();
        if (null === $stylesheets) {
            $context->warn('<Style>: the renderer reads no stylesheets of an e-mail');

            return '';
        }
        if ('' === $this->href) {
            // The CSS of the template: Twig escaped it as HTML (> of .a > .b)
            $css = trim(html_entity_decode($context->children(), \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
            if ('' === $css) {
                $context->warn('<Style> without href and without CSS', 'Give a file, <Style href="emails/css/welcome.css" />, or the CSS: <Style>.note { padding: 12px; }</Style>.');
            } else {
                $stylesheets->addCss('style:'.hash('xxh128', $css), $css);
            }

            return '';
        }
        try {
            $stylesheets->add($this->href);
        } catch (\Throwable $exception) {
            $context->warn(\sprintf('<Style href="%s"> is not found', $this->href), $exception->getMessage());
        }

        return '';
    }
}
