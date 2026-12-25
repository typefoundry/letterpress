<?php

namespace Typefoundry\Letterpress\Tests\Infrastructure\Css;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Infrastructure\Css\CssInliner;

final class CssInlinerQuotesTest extends TestCase
{
    public function testAStyleWithAQuotedFontIsInDoubleQuotes(): void
    {
        $html = (new CssInliner())->inline('<p class="track">a</p>', '.track { font-family: "Courier New", monospace; color: #18181b; }');

        self::assertStringContainsString('<p class="track" style="font-family: \'Courier New\',monospace; color: #18181b;">a</p>', $html);
    }

    /**
     * The quotes as each version of libxml writes them.
     */
    public function testTheQuotesOfAStyleWhateverTheVersionOfLibxml(): void
    {
        $expected = '<p style="font-family: \'Courier New\',monospace">a</p>';

        self::assertSame($expected, CssInliner::doubleQuotedStyles('<p style=\'font-family: "Courier New",monospace\'>a</p>'));
        self::assertSame($expected, CssInliner::doubleQuotedStyles('<p style="font-family: &quot;Courier New&quot;,monospace">a</p>'));

        $both = '<p style="font-family: &quot;It\'s&quot;">a</p>';
        self::assertSame($both, CssInliner::doubleQuotedStyles($both));
    }

    public function testMsoLineHeightRuleBeforeALineHeightInPx(): void
    {
        $html = (new CssInliner())->inline('<p class="a">a</p><p class="b">b</p><div style="height: 4px">c</div>', '.a { font-size: 16px; line-height: 24px; } .b { line-height: 1.5; }');

        self::assertStringContainsString('<p class="a" style="mso-line-height-rule: exactly; font-size: 16px; line-height: 24px;">a</p>', $html);
        self::assertStringContainsString('<p class="b" style="line-height: 1.5;">b</p>', $html);
        self::assertSame(1, substr_count($html, 'mso-line-height-rule'));
    }
}
