<?php

namespace Typefoundry\Letterpress\Tests\Rendering;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Rendering\TagTrace;

final class TagTraceTest extends TestCase
{
    #[DataProvider('elements')]
    public function testTheElementsAtTheTopGetTheTag(string $html, string $expected): void
    {
        $trace = new TagTrace();

        self::assertSame($expected, $trace->during(static fn (): string => $trace->mark($html, 'x')));
        // The e-mails that are sent
        self::assertSame($html, $trace->mark($html, 'x'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function elements(): iterable
    {
        yield 'inside' => ['<div class="a"><p>b</p></div>', '<div data-lp-tag="x" class="a"><p>b</p></div>'];
        yield 'several' => ['<p>a</p><img src="b.png" alt="1 > 0"><p>c</p>', '<p data-lp-tag="x">a</p><img data-lp-tag="x" src="b.png" alt="1 > 0"><p data-lp-tag="x">c</p>'];
        yield 'an element of two tags' => ['<p data-lp-tag="y" class="a">b</p>', '<p data-lp-tag="x y" class="a">b</p>'];
        yield 'Outlook' => ['<!--[if mso]><table><tr><td><![endif]--><p>a</p><!--[if mso]></td></tr></table><![endif]-->', '<!--[if mso]><table><tr><td><![endif]--><p data-lp-tag="x">a</p><!--[if mso]></td></tr></table><![endif]-->'];
        yield 'a part for Outlook' => ['<lp-mso><p>a</p></lp-mso>', '<lp-mso><p>a</p></lp-mso>'];
        yield 'text' => ['a < b', 'a < b'];
        yield 'styles' => ['<style>a > b {}</style>', '<style>a > b {}</style>'];
    }

    public function testItIsOffAfterAnError(): void
    {
        $trace = new TagTrace();
        try {
            $trace->during(static fn () => throw new \LogicException());
        } catch (\LogicException) {
        }

        self::assertFalse($trace->isOn());
        self::assertSame('<p>a</p>', $trace->mark('<p>a</p>', 'x'));
        self::assertSame('<p>a</p>', $trace->during(static fn (): string => $trace->mark('<p>a</p>', null)));
    }
}
