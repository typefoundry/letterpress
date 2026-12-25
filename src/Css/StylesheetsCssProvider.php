<?php

namespace Typefoundry\Letterpress\Css;

use Typefoundry\Letterpress\Infrastructure\Css\CssInliner;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Theme\Themes;

/**
 * The stylesheets the e-mail adds for itself (<Style href="...">, <Style>...</Style>): inlined as the CSS of the theme.
 * Their rules with a token color (var(--color-x)) get their dark mode in <head> (Theme::darkCssOf()).
 */
final class StylesheetsCssProvider implements CssProviderInterface, HeadCssInterface
{
    private readonly ?Themes $themes;

    public function __construct(
        private readonly Stylesheets $stylesheets,
        Theme|Themes|null $theme = null,
    ) {
        $this->themes = null !== $theme ? Themes::of($theme) : null;
    }

    public function getCss(string $html): string
    {
        // .a > .b as .a .b: the boxes are in tables in the HTML, as CssClassProps reads it; var(--color-x) as its color
        $css = CssClassProps::childToDescendant($this->stylesheets->css());

        return null !== $this->themes ? $this->themes->current()->resolveVariables($css) : $css;
    }

    public function getHeadCss(string $html): string
    {
        $css = $this->stylesheets->css();
        if (null === $this->themes || '' === $css) {
            return '';
        }

        return $this->themes->current()->darkCssOf(CssInliner::usedRules($html, CssClassProps::childToDescendant($css)));
    }
}
