<?php

namespace Typefoundry\Letterpress\Tests\Text;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Text\HtmlToTextConverter;

final class HtmlToTextConverterTest extends TestCase
{
    public function testConvert(): void
    {
        $html = <<<'HTML'
            <!DOCTYPE html>
            <html><head><title>Subject</title><style>.a { color: red; }</style></head>
            <body>
                <div class="lp-preview" data-skip-in-text="true">The preview text</div>
                <div style="display: none">Hidden</div>
                <!--[if mso]><table><tr><td><![endif]-->
                <h1>Thank you,   Ann!</h1>
                <p>Your order is on its way.<br>Track it below.</p>
                <table>
                    <tr><td>Headphones</td><td>99.90 EUR</td></tr>
                    <tr><td>Case</td><td>30.00 EUR</td></tr>
                </table>
                <hr>
                <ul><li>Fast</li><li>Free</li></ul>
                <p><a href="https://example.com/track">Track the parcel</a> or <a href="https://example.com">https://example.com</a></p>
                <p><a href="mailto:help@example.com">Write to us</a> <a href="#top">Top</a></p>
                <img src="logo.png" alt="Store">
            </body></html>
            HTML;

        self::assertSame(
            <<<'TEXT'
                Thank you, Ann!

                Your order is on its way.
                Track it below.

                Headphones 99.90 EUR
                Case 30.00 EUR

                ----------------------------------------

                - Fast
                - Free

                Track the parcel (https://example.com/track) or https://example.com

                Write to us (help@example.com) Top

                Store
                TEXT,
            (new HtmlToTextConverter())->convert($html),
        );
    }

    public function testPlaceholdersOfCommentsStay(): void
    {
        self::assertSame(
            "lpph0011aabbx0x\nItem\nlpph0011aabbx1x",
            (new HtmlToTextConverter())->convert('<table><!--lpph0011aabbx0x--><tr><td>Item</td></tr><!--lpph0011aabbx1x--></table>'),
        );
    }
}
