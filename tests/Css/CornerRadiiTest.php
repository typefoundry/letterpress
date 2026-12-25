<?php

namespace Typefoundry\Letterpress\Tests\Css;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Css\CornerRadii;

final class CornerRadiiTest extends TestCase
{
    #[DataProvider('provideStyles')]
    public function testTheCornersOfAStyle(string $style, string $expected): void
    {
        self::assertSame('<td class="a" style="'.$expected.'">x</td>', CornerRadii::toLonghand('<td class="a" style="'.$style.'">x</td>'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideStyles(): iterable
    {
        $corners = static fn (string ...$v): string => vsprintf('border-top-left-radius: %s; border-top-right-radius: %s; border-bottom-right-radius: %s; border-bottom-left-radius: %s', $v);

        yield 'four values' => ['color: red; border-radius: 14px 0px 0px 14px; padding: 0;', 'color: red; '.$corners('14px', '0px', '0px', '14px').'; padding: 0;'];
        yield 'three values' => ['border-radius:1px 2px 3px', $corners('1px', '2px', '3px', '2px')];
        yield 'two values' => ['border-radius: 4px 50%;', $corners('4px', '50%', '4px', '50%').';'];
        yield 'important' => ['border-radius: 4px 0 !important;', $corners('4px !important', '0 !important', '4px !important', '0 !important').';'];
        yield 'the same values' => ['border-radius: 6px 6px 6px 6px;', 'border-radius: 6px;'];
        yield 'one value' => ['border-radius: 6px;', 'border-radius: 6px;'];
        yield 'an ellipse' => ['border-radius: 6px 0 / 4px 0;', 'border-radius: 6px 0 / 4px 0;'];
        yield 'a construction' => ['border-radius: {{ r }} 0;', 'border-radius: {{ r }} 0;'];
    }

    public function testOnlyInTheStyleOfATag(): void
    {
        $html = '<style>@media (max-width: 600px) { .a { border-radius: 14px 14px 0 0 !important; } }</style><p>border-radius: 1px 2px;</p>';

        self::assertSame($html, CornerRadii::toLonghand($html));
    }
}
