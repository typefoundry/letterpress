<?php

namespace Typefoundry\Letterpress\Tests\Infrastructure\Css;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Infrastructure\Css\CssInliner;

final class LongHexColorsTest extends TestCase
{
    public function testShortColorsAreLong(): void
    {
        $html = (new CssInliner())->inline('<html><head><style>@media (max-width:600px){.a{color:#fff !important}}</style></head><body><td class="a">x</td><a href="#abc" class="b">#abc</a></body></html>', '.a { background-color: #ffffff; } .b { color: #FF0000; }');

        self::assertStringContainsString('background-color: #ffffff;', $html);
        self::assertStringContainsString('bgcolor="#ffffff"', $html);
        self::assertStringContainsString('color: #ff0000', strtolower($html));
        self::assertMatchesRegularExpression('/color: ?#ffffff !important/', $html);
        // Not in links and text
        self::assertStringContainsString('href="#abc"', $html);
        self::assertStringContainsString('>#abc</a>', $html);

        // A style in single quotes: its value has double quotes (font-family: "Inter")
        self::assertSame("<td style='font-family: \"Inter\"; background-color: #FFFFFF;'>", CssInliner::longHexColors("<td style='font-family: \"Inter\"; background-color: #FFF;'>"));
    }

    public function testTheRulesOfClassesTheHtmlHasNotAreLeftOut(): void
    {
        $css = '.a { color: red; } .b, .text-\\[rgb\\(1\\,2\\,3\\)\\] { color: blue; } .c:not(.x) { margin: 0; } p { padding: 0; } @media (max-width: 600px) { .zz { color: red; } }';
        $used = CssInliner::usedRules('<p class="text-[rgb(1,2,3)] c">x</p>', $css);

        // .a and .b are not in the HTML; a class in :not() is not wanted; a tag, an at-rule stay
        self::assertSame(".text-\\[rgb\\(1\\,2\\,3\\)\\] { color: blue; }\n.c:not(.x) { margin: 0; }\np { padding: 0; }\n@media (max-width: 600px) { .zz { color: red; } }\n", $used);
    }
}
