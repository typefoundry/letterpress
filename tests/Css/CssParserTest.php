<?php

namespace Typefoundry\Letterpress\Tests\Css;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Css\CssParser;

final class CssParserTest extends TestCase
{
    public function testBlocksKeepBracesAndSemicolonsOfStrings(): void
    {
        $css = '@import url("a;b.css"); .a::after { content: "}"; } /* .x { } */ .b { background: url(\'c;d.png\'); }';

        self::assertSame([['.a::after', ' content: "}"; '], ['.b', ' background: url(\'c;d.png\'); ']], CssParser::blocks($css));
    }

    public function testCommentsAreRemovedButNotInStrings(): void
    {
        self::assertSame('.a { content: "/* not a comment */"; } .b {}', CssParser::withoutComments('.a { content: "/* not a comment */"; } /* one */.b {}'));
    }

    public function testRulesOfTheAtRulesTooWithTheirPrelude(): void
    {
        $css = '.a { color: red; } @media (max-width: 600px) { .b { padding: 0; } @supports (display: grid) { .c { gap: 1px; } } } @font-face { font-family: X; }';

        self::assertSame([
            ['selectors' => '.a', 'declarations' => ' color: red; ', 'media' => ''],
            ['selectors' => '.b', 'declarations' => ' padding: 0; ', 'media' => '@media (max-width: 600px)'],
            ['selectors' => '.c', 'declarations' => ' gap: 1px; ', 'media' => '@media (max-width: 600px) @supports (display: grid)'],
            ['selectors' => '@font-face', 'declarations' => ' font-family: X; ', 'media' => ''],
        ], CssParser::rules($css));
    }

    public function testAtRules(): void
    {
        self::assertSame(
            [['name' => 'import', 'condition' => ' url(x.css)'], ['name' => 'media', 'condition' => ' (max-width: 600px) ']],
            CssParser::atRules('@import url(x.css); /* @layer x; */ @media (max-width: 600px) { .a { b: c; } }'),
        );
    }

    public function testSelectorsOfAList(): void
    {
        self::assertSame(
            ['.a', '.text-\\[rgb\\(1\\,2\\,3\\)\\]', ':is(.b, .c) > .d', '[title="x,y"]'],
            CssParser::selectors('.a, .text-\\[rgb\\(1\\,2\\,3\\)\\],:is(.b, .c) > .d , [title="x,y"]'),
        );
    }
}
