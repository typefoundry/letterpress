<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;
use Typefoundry\Letterpress\Theme\Theme;

/**
 * <Head>: the <head> of the e-mail, with the <meta> every mail client needs. Inside it:
 * - <Style href="emails/css/welcome.css" /> or <Style>...</Style>: the CSS of this e-mail;
 * - <Meta name="..." content="..." />: a <meta> of your own; <Font>: a web font.
 * title: the <title>; by default the subject of the e-mail ({{ this.subject }}, getSubject() of its class).
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Head')]
final class Head implements RendersHtml
{
    public string $title = '';

    public function render(RenderContext $context): string
    {
        $e = $context->e(...);
        $a = $context->attributes();
        $t = $context->theme();

        return '<head '.$a.'>'."\n"
            .'    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">'."\n"
            .'    <meta name="viewport" content="width=device-width, initial-scale=1.0">'
            // Apple Mail does not scale the e-mail on its own
            .'<meta name="x-apple-disable-message-reformatting">'
            // iOS turns dates, addresses and phone numbers into blue links otherwise
            .'<meta name="format-detection" content="telephone=no, date=no, address=no, email=no">'
            // The e-mail has its own dark colors: the mail clients that read these do not invert it; "light only" of the
            // theme: the Gmail apps do not recolor it either
            .self::colorScheme($t)
            // Outlook for Windows: no scaling of images on high DPI screens
            .'<!--[if mso]><noscript><xml><o:OfficeDocumentSettings><o:AllowPNG/><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript><![endif]-->'
            // Outlook for Windows (Word) only: no gap around the tables, as MJML and Maizzle do. In a conditional comment:
            // the inliner and the other mail clients do not see it
            .'<!--[if mso]><style type="text/css">table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; }</style><![endif]-->'
            .($this->title ? '    <title>'.$e($this->title).'</title>' : '')
            .'    '.$context->children().'</head>';
    }

    /**
     * The <meta> of the color scheme: "light dark" of a theme with dark colors, "light only" when the theme says so.
     */
    private static function colorScheme(Theme $theme): string
    {
        $scheme = match (true) {
            Theme::COLOR_SCHEME_LIGHT_ONLY === $theme->colorScheme => [Theme::COLOR_SCHEME_LIGHT_ONLY, 'light'],
            $theme->hasDarkMode() => [Theme::COLOR_SCHEME_LIGHT_DARK, Theme::COLOR_SCHEME_LIGHT_DARK],
            default => null,
        };

        return null === $scheme ? '' : '    <meta name="color-scheme" content="'.$scheme[0].'">'."\n".'    <meta name="supported-color-schemes" content="'.$scheme[1].'">';
    }
}
