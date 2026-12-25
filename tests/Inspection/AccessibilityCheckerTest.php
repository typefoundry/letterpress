<?php

namespace Typefoundry\Letterpress\Tests\Inspection;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Inspection\Accessibility\AccessibilityChecker;

final class AccessibilityCheckerTest extends TestCase
{
    public function testALayoutTableWithoutARoleIsReported(): void
    {
        self::assertStringContainsString('1 layout table without role="presentation"', $this->messages('<table><tr><td>Hi</td></tr></table>'));
    }

    public function testATableWithARoleOfItsOwnIsNotALayoutTable(): void
    {
        // A table with role="list": a screen reader reads it as a list
        self::assertStringNotContainsString('layout table', $this->messages('<table role="list"><tr><td>•</td><td>Item</td></tr></table>'));
    }

    public function testATableOfDataWithoutAHeadIsNotALayoutTable(): void
    {
        // <Table> of key and value, without head: a table of data on purpose
        self::assertStringNotContainsString('layout table', $this->messages('<table class="lp-table facts"><tr><td>IP</td><td>185.12.44.7</td></tr></table>'));
        self::assertStringNotContainsString('layout table', $this->messages('<table><caption>Booking</caption><tr><td>Nights</td><td>2</td></tr></table>'));
    }

    public function testSmallTextIsOneHintForAllItsSizes(): void
    {
        self::assertSame(
            '[info] No headings: screen reader users move through an e-mail by its headings. Make the title a <Heading h1>, the sections <Heading h2>.'."\n"
            .'[info] Text of 9–12px: small for a phone (2 times). "Terms": 13px at least; iOS enlarges smaller text and may break the layout.',
            $this->messages('<p style="font-size: 12px">Terms</p><p style="font-size: 9px">Address</p><p style="font-size: 14px">Text</p>'),
        );
    }

    private function messages(string $body): string
    {
        $warnings = (new AccessibilityChecker())->check('<!DOCTYPE html><html lang="en"><head><title>T</title></head><body>'.$body.'</body></html>');

        return implode("\n", array_map(static fn ($warning): string => (string) $warning, $warnings));
    }
}
