<?php

namespace Typefoundry\Letterpress\Tests\Css;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Css\ResponsiveCssProvider;
use Typefoundry\Letterpress\Theme\Theme;

final class ResponsiveCssProviderTest extends TestCase
{
    public function testRulesOfTheClassesOfTheHtmlOnly(): void
    {
        $css = (new ResponsiveCssProvider(new Theme(mobileBreakpoint: 480)))->getCss(
            '<div class="lp-column lp-mw-33_3333p"></div><div class="lp-column lp-mw-120px"></div>'
            .'<div class="lp-column lp-mw-33_3333p"></div><td class="lp-mp-16-8"></td><td class="x lp-mp-0"></td>',
        );

        self::assertSame(
            "@media only screen and (max-width: 480px) {\n"
            .".lp-mp-0 { padding: 0 !important; }\n"
            .".lp-mp-16-8 { padding: 16px 8px !important; }\n"
            .".lp-mw-120px { width: 120px !important; max-width: 100% !important; }\n"
            .".lp-mw-33_3333p { width: 33.3333% !important; max-width: 33.3333% !important; }\n"
            .'}',
            $css,
        );
    }

    public function testHeightAndAlignOnPhones(): void
    {
        $css = (new ResponsiveCssProvider())->getCss('<td class="lp-mh-24 x"></td><td class="lp-ma-center"></td><p class="lp-ma-left lp-mh-24"></p><td class="lp-ma-justify lp-mh-x"></td>');

        self::assertSame(
            "@media only screen and (max-width: 600px) {\n"
            .".lp-ma-center { text-align: center !important; }\n"
            .".lp-ma-left { text-align: left !important; }\n"
            .".lp-mh-24, .lp-mh-24 td { height: 24px !important; line-height: 24px !important; }\n"
            .'}',
            $css,
        );
    }

    public function testDarkColorsGoToTheHead(): void
    {
        $provider = new ResponsiveCssProvider();
        $html = '<td class="lp-section-cell lp-dbg-000000 lp-dc-eeeeee"></td><td class="lp-dbc-333 lp-dbg-000000"></td>';

        // Not with the rules for phones: [data-ogsb] of Outlook.com matches nothing when the e-mail is built
        self::assertSame('', $provider->getCss($html));
        self::assertSame(
            "@media (prefers-color-scheme: dark) {\n"
            .".lp-dbc-333 { border-color: #333 !important; }\n"
            .".lp-dbg-000000 { background-color: #000000 !important; }\n"
            .".lp-dc-eeeeee { color: #eeeeee !important; }\n"
            ."}\n"
            ."[data-ogsc] .lp-dbc-333 { border-color: #333 !important; }\n"
            ."[data-ogsb] .lp-dbg-000000 { background-color: #000000 !important; }\n"
            .'[data-ogsc] .lp-dc-eeeeee { color: #eeeeee !important; }',
            $provider->getHeadCss($html),
        );

        self::assertSame('', $provider->getHeadCss('<td class="lp-section-cell lp-dbg-red my-lp-dc-ffffff lp-dc-ffffffx"></td>'));
    }

    public function testNothingWithoutTheClasses(): void
    {
        self::assertSame('', (new ResponsiveCssProvider())->getCss('<div class="lp-column my-lp-mw-50p lp-mw-50px-x">lp-mw-</div>'));
    }
}
