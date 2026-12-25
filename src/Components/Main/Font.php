<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;
use Typefoundry\Letterpress\Theme\Theme;

/**
 * <Font family="Inter" fallback="Arial, sans-serif" url="https://.../inter.woff2" format="woff2" weight="400" />,
 * inside <Head>. Web fonts work in few mail clients (Apple Mail, iOS, some Android ones),
 * the others take the fallback; Outlook takes the first fallback font Windows has (mso-font-alt).
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Font')]
final class Font implements RendersHtml
{
    public string $family;

    public string $fallback = 'Arial, sans-serif';

    public string $url = '';

    public string $format = 'woff2';

    public int|string $weight = 400;

    public string $fontStyle = 'normal';

    public function render(RenderContext $context): string
    {
        $family = "'".addcslashes($this->family, "'\\")."', ".$this->fallback;
        $fontFace = "@font-face { font-family: '".addcslashes($this->family, "'\\")."'; font-style: ".$this->fontStyle.'; font-weight: '.$this->weight
            ."; mso-font-alt: '".Theme::windowsFont($this->family, $this->fallback)."';"
            .('' !== $this->url ? ' src: url('.$this->url.") format('".$this->format."');" : '').' }';
        // The font of the e-mail where the theme gives one: the texts inside the body, the headings, the buttons;
        // not "* { }", which the inliner would put on every tag, <head> and <meta> too
        $css = $fontFace."\n".'.lp-body-cell, .lp-heading, .lp-button { font-family: '.$family.'; }';

        $stylesheets = $context->stylesheets();
        if (null !== $stylesheets) {
            $stylesheets->addCss('font:'.hash('xxh128', $css), $css);

            return '';
        }
        $e = $context->e(...);

        return '<style>'.$e($css).'</style>';
    }
}
