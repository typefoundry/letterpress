<?php

namespace Typefoundry\Letterpress\Css;

use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Theme\Themes;

/**
 * The styles of the built-in components that come from the theme: inlined after their fixed defaults
 * (templates/styles/components.css) and before the stylesheets of the application.
 * The web fonts and the dark mode of the theme go into <head> as they are.
 */
final class ThemeCssProvider implements CssProviderInterface, HeadCssInterface
{
    /**
     * Kept in <head>, never inlined (they match nothing when the e-mail is built): the dates, addresses, phone
     * numbers and codes Apple Mail turns into links keep the look of the text around them, and the links of the
     * "View in browser" bar of Outlook.com get no padding of their own.
     */
    private const CLIENT_FIXES = 'a[x-apple-data-detectors] { color: inherit !important; text-decoration: none !important; font-size: inherit !important; font-family: inherit !important; font-weight: inherit !important; line-height: inherit !important; }'
        ."\n".'#outlook a { padding: 0; }';

    private readonly Themes $themes;

    public function __construct(
        Theme|Themes $theme,
    ) {
        $this->themes = Themes::of($theme);
    }

    public function getCss(string $html): string
    {
        return $this->themes->current()->css();
    }

    public function getHeadCss(string $html): string
    {
        return trim(self::CLIENT_FIXES."\n".$this->themes->current()->fontFaceCss()."\n".$this->themes->current()->darkCss($html));
    }
}
