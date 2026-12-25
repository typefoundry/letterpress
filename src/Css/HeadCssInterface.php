<?php

namespace Typefoundry\Letterpress\Css;

/**
 * A CSS provider with rules that must not go through the inliner: they are put into <head> as they are, after it.
 * For the selectors that match nothing when the e-mail is built and would be dropped: [data-ogsc] of Outlook.com
 * in the dark mode, @font-face.
 */
interface HeadCssInterface
{
    public function getHeadCss(string $html): string;
}
