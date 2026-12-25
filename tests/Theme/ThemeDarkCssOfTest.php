<?php

namespace Typefoundry\Letterpress\Tests\Theme;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Theme\Theme;

final class ThemeDarkCssOfTest extends TestCase
{
    public function testTheRulesWithATokenColorGetTheDarkOne(): void
    {
        $theme = new Theme(colors: ['heading' => '#18181b', 'surface' => '#ffffff', 'border' => '#e4e4e7'], darkColors: ['heading' => '#f4f4f5', 'surface' => '#18181b', 'border' => '#27272a']);

        $css = $theme->darkCssOf('.track { font-weight: 700; color: var(--color-heading); }'
            .'.card, .tile { background: var(--color-surface); border: 1px solid var(--color-border); }'
            .'.plain { color: #000; } @media (max-width: 600px) { .m { color: var(--color-heading); } }');

        self::assertSame(
            "@media (prefers-color-scheme: dark) {\n"
            .".track { color: #f4f4f5 !important; }\n"
            .".card, .tile { background-color: #18181b !important; border-color: #27272a !important; }\n"
            .".plain { color: #000 !important; }\n"
            ."}\n"
            ."[data-ogsc] .track { color: #f4f4f5 !important; }\n"
            ."[data-ogsc] .card, [data-ogsc] .tile { border-color: #27272a !important; }\n"
            ."[data-ogsb] .card, [data-ogsb] .tile { background-color: #18181b !important; }\n"
            .'[data-ogsc] .plain { color: #000 !important; }',
            $css,
        );
    }

    public function testTheDarkRulesOfTheStylesheetWinOverTheInlinedColors(): void
    {
        $theme = new Theme(colors: ['surface' => '#ffffff'], darkColors: ['surface' => '#18181b']);

        $css = $theme->darkCssOf('@media (prefers-color-scheme: dark) { .a { color: #eee; background-color: var(--color-surface) !important; } } .a { color: #222; border: 1px solid #333; }');

        // The light color that is not a token stays, the dark one of the same class comes after it
        self::assertSame(
            "@media (prefers-color-scheme: dark) {\n"
            .".a { color: #222 !important; border-color: #333 !important; }\n"
            .".a { color: #eee !important; background-color: #18181b !important; }\n"
            ."}\n"
            ."[data-ogsc] .a { color: #222 !important; border-color: #333 !important; }\n"
            ."[data-ogsc] .a { color: #eee !important; }\n"
            .'[data-ogsb] .a { background-color: #18181b !important; }',
            $css,
        );
    }

    public function testNothingWithoutADarkMode(): void
    {
        self::assertSame('', (new Theme(colors: ['heading' => '#18181b']))->darkCssOf('.a { color: var(--color-heading); }'));
    }
}
