<?php

namespace Typefoundry\Letterpress\Tests\Css;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Css\LongWords;

final class LongWordsTest extends TestCase
{
    private const LONG = 'Donaudampfschifffahrtsgesellschaft';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideHtml(): iterable
    {
        yield 'a paragraph with a style' => ['<p style="margin: 0;">A '.self::LONG.'</p>', '<p style="word-break: break-word; margin: 0;">A '.self::LONG.'</p>'];
        yield 'an element without a style' => ['<li>'.self::LONG.'</li>', '<li style="word-break: break-word;">'.self::LONG.'</li>'];
        yield 'after a tag closed or empty: the element around' => ['<p>Hi <b>x</b><br>'.self::LONG.'</p><p>b</p>', '<p style="word-break: break-word;">Hi <b>x</b><br>'.self::LONG.'</p><p>b</p>'];
        yield 'two words, two elements' => ['<td>'.self::LONG.'<i>'.self::LONG.'</i></td>', '<td style="word-break: break-word;">'.self::LONG.'<i style="word-break: break-word;">'.self::LONG.'</i></td>'];
        foreach ([
            'short words' => '<p>A usual text with words of a usual length, €1,035.00</p>',
            'entities are one character' => '<p>&lt;&lt;&lt;&lt;&lt;&lt;&lt;&lt;</p>',
            'hyphens and Chinese break' => '<p>one-two-three-four-five-six 您的订单已发货请注意查收感谢您的购买欢迎再次光临我们的商店</p>',
            'a guarded construction' => '<p>lpph0011aabbx0xlpph0011aabbx1x</p>',
            'its own rule' => '<p style="word-break: break-all">'.self::LONG.'</p>',
            'hidden' => '<div style="display: none">'.self::LONG.'</div>',
            'not a text' => '<pre>'.self::LONG.'</pre><style>.'.self::LONG.' { color: red }</style><!--[if mso]><p>'.self::LONG.'</p><![endif]--><a href="https://example.com/'.self::LONG.'">a</a>',
            'no element around' => self::LONG,
        ] as $name => $html) {
            yield $name => [$html, $html];
        }
    }

    #[DataProvider('provideHtml')]
    public function testBreakable(string $html, string $expected): void
    {
        self::assertSame($expected, LongWords::breakable($html));
    }
}
