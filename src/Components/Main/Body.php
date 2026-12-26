<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\Box;
use Typefoundry\Letterpress\Rendering\BoxComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;

/**
 * <Body class="page">: the background around the e-mail and the space above and below it.
 *
 * Its look is CSS, of its class: .page { padding: 40px 0; background-color: var(--color-background); }. Yahoo and AOL
 * turn <body> into a <div> and drop its styles, so the class goes to the inner cell; the background goes to <body> too.
 * Without a background the one of the theme is used. A background and a color of its own stay in the dark mode, only a
 * token of the theme switches (lp-page-bg, lp-page-color are for the ones of the theme: its dark rules).
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Body')]
final class Body implements BoxComponent
{
    /** Between the components right inside it: gap of the CSS of its class, gap: 16px; */
    public int|string $gap = '';

    /** The gap on phones */
    public int|string $mobileGap = '';

    public int|string $padding = 0;

    public int|string $mobilePadding = '';

    public string $background = '';

    public string $darkBackground = '';

    public string $color = '';

    public string $darkColor = '';

    public string $align = '';

    public string $mobileAlign = '';

    public function render(RenderContext $context): string
    {
        $e = $context->e(...);
        $t = $context->theme();
        $background = '' !== $this->background ? $t->color($this->background) : '';
        $pageBackground = $t->hasDarkMode() && '' === $this->background.$this->darkBackground ? 'lp-page-bg' : '';
        // The language of <Html> on the first element of the body: Gmail, Outlook.com and others keep the body only
        $language = $context->inherited(RenderContext::LANGUAGE);
        $languageAttributes = \is_array($language)
            ? ' lang="'.$e((string) ($language['lang'] ?? '')).'" dir="'.$e((string) ($language['dir'] ?? 'ltr')).'"'
            : '';

        return '<body '.Box::outerAttributes($context)->defaults([
            'class' => RenderContext::classes(['lp-body', $pageBackground, '' !== $this->background ? $t->colorClass('bg', $this->background) : '', Box::darkClass('bg', $t, $this->darkBackground)]),
            'style' => '' !== $background ? 'background-color: '.$background.';' : null,
        ]).'>'."\n"
            .'    <table role="presentation" width="100%" align="center" border="0" cellpadding="0" cellspacing="0" class="lp-body-table"'.$languageAttributes.'>'."\n"
            .'        <tr>'."\n"
            .'            <td'.Box::cell($context, $this, ['lp-body-cell', $pageBackground, $t->hasDarkMode() && '' === $this->color.$this->darkColor ? 'lp-page-color' : '']).'>'."\n"
            .'                '.Box::children($context, $this).'            </td>'."\n"
            .'        </tr>'."\n"
            .'    </table>'."\n"
            .'</body>';
    }
}
