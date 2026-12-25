<?php

namespace Typefoundry\Letterpress\Css;

/**
 * The prefix of the classes the components put on their tags (lp-text, lp-button-cell) and of the ones made of a
 * value, which the CSS of the engine finds in the e-mail: lp-bg-surface (a token in the dark mode), lp-dbg-000000
 * (dark:background), lp-mw-50p, lp-mp-16-24, lp-mh-24, lp-ma-center (phones). The prefix keeps them apart from the
 * classes of the application and of Tailwind; it is short, as each one is repeated in the HTML of the e-mail.
 */
final class CssClass
{
    public const PREFIX = 'lp-';

    /**
     * A class of the engine: of('mp', '16', '24') → "lp-mp-16-24".
     */
    public static function of(string ...$parts): string
    {
        return self::PREFIX.implode('-', $parts);
    }
}
