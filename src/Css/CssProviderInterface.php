<?php

namespace Typefoundry\Letterpress\Css;

/**
 * CSS to inline into a rendered e-mail.
 */
interface CssProviderInterface
{
    public function getCss(string $html): string;
}
