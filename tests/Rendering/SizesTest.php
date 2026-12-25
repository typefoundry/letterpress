<?php

namespace Typefoundry\Letterpress\Tests\Rendering;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Rendering\Sizes;

final class SizesTest extends TestCase
{
    public function testColumnWidth(): void
    {
        self::assertSame(200, Sizes::columnWidth('', 600, 3));
        self::assertSame(150, Sizes::columnWidth('25%', 600, 1));
        self::assertSame(220, Sizes::columnWidth('220px', 600, 1));
        self::assertSame(220, Sizes::columnWidth('220', 600, 1));
        // Not wider than the row
        self::assertSame(600, Sizes::columnWidth('900', 600, 1));
    }

    public function testAutoColumnWidth(): void
    {
        self::assertSame(416, Sizes::autoColumnWidth(['120', ''], 536));
        self::assertSame(225, Sizes::autoColumnWidth(['25%', '', ''], 600));
        // No column without width, nothing given, no room left: the equal shares
        self::assertNull(Sizes::autoColumnWidth(['50%', '50%'], 600));
        self::assertNull(Sizes::autoColumnWidth([], 600));
        self::assertNull(Sizes::autoColumnWidth(['600', ''], 600));
    }

    public function testMobileWidthClass(): void
    {
        self::assertSame('lp-mw-100p', Sizes::mobileWidthClass('100%'));
        self::assertSame('lp-mw-40p', Sizes::mobileWidthClass('40%'));
        self::assertSame('lp-mw-33_33p', Sizes::mobileWidthClass('33.33%'));
        self::assertSame('lp-mw-33_3333p', Sizes::mobileWidthClass('1/3'));
        self::assertSame('lp-mw-100p', Sizes::mobileWidthClass('full'));
        self::assertSame('lp-mw-120px', Sizes::mobileWidthClass('120px'));
        self::assertSame('lp-mw-120px', Sizes::mobileWidthClass('120'));
        // The share of the row on the desktop
        self::assertSame('lp-mw-25p', Sizes::mobileWidthClass('auto', 140, 560));
        // Not wider than the row
        self::assertSame('lp-mw-100p', Sizes::mobileWidthClass('150%'));
        self::assertSame('', Sizes::mobileWidthClass(''));
        self::assertSame('', Sizes::mobileWidthClass('wide'));
        self::assertSame('', Sizes::mobileWidthClass('1/0'));
    }

    public function testMobilePaddingClass(): void
    {
        self::assertSame('lp-mp-16', Sizes::mobilePaddingClass('16'));
        self::assertSame('lp-mp-24-16', Sizes::mobilePaddingClass('24px 16px'));
        self::assertSame('lp-mp-0', Sizes::mobilePaddingClass('0'));
        self::assertSame('lp-mp-0-8', Sizes::mobilePaddingClass('0 8'));
        self::assertSame('', Sizes::mobilePaddingClass(''));
    }

    public function testPadding(): void
    {
        self::assertSame(64, Sizes::horizontalPadding('32'));
        self::assertSame(48, Sizes::horizontalPadding('16 24'));
        self::assertSame(20, Sizes::horizontalPadding('8px 16px 8px 4px'));
        self::assertSame(0, Sizes::horizontalPadding(0));

        self::assertSame('16px 24px', Sizes::cssPadding('16 24'));
        self::assertSame('32px', Sizes::cssPadding(32));
        self::assertSame('6px', Sizes::cssSize(6));
        self::assertSame('50%', Sizes::cssSize('50%'));
    }

    public function testMobileWidths(): void
    {
        foreach (['' => false, '100%' => false, 'full' => false, '1/1' => false, '50%' => true, '1/2' => true, 'auto' => true, '160px' => true] as $width => $own) {
            self::assertSame($own, Sizes::mobileWidths([['', '', ''], ['50%', '', $width]]), $width);
        }
    }
}
