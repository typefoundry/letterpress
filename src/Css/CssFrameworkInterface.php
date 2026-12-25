<?php

namespace Typefoundry\Letterpress\Css;

/**
 * A CSS framework of utility classes, as Tailwind: a CSS provider (the CSS of the classes of the e-mail) that gives
 * the CSS of one class too. By it, its classes on a box are the props of the box: p-8 is padding="32", bg-soft
 * background="soft" (PropsResolver), so the padding counts in the widths and Outlook gets its bgcolor.
 */
interface CssFrameworkInterface extends CssProviderInterface
{
    /**
     * The CSS the framework makes of one class: [mode, declarations], the mode '' for the class alone, 'mobile' or
     * 'dark' for its variants of the phones and of the dark mode; null for a class that is not of the framework.
     *
     * "p-8" → ['', 'padding: 32px'], "mobile:px-4" → ['mobile', 'padding-left: 16px; padding-right: 16px'].
     *
     * @return array{0: string, 1: string}|null
     */
    public function declarationsOf(string $class): ?array;
}
