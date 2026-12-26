<?php

namespace Typefoundry\Letterpress\Tests\Lint;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Inspection\Lint\DarkModeLinter;

final class DarkModeLinterTest extends TestCase
{
    private const DARK = '@media (prefers-color-scheme: dark) { .lp-text { color: #eeeeee !important; } .night { background-color: #111111 !important; } .lp-light-only { display: none !important; } .lp-dark-only { display: block !important; } }';

    public function testALightBoxWithTheLightTextOfTheDarkMode(): void
    {
        $warnings = (new DarkModeLinter())->lint(self::email('<td class="lp-section-cell notice" style="background-color:#eef2ff"><p class="lp-text" style="color:#222222">We are closed</p><p class="lp-text" style="color:#222222">Until Monday</p></td>'));

        self::assertCount(1, $warnings);
        self::assertSame('Hard to read in the dark mode, .notice: the text is #eeeeee on #eef2ff, a contrast of 1.0', $warnings[0]->message);
        self::assertStringContainsString('Found: "We are closed"', $warnings[0]->hint);
        self::assertSame(2, $warnings[0]->count);
    }

    public function testTheTextsOfTheDarkModeOnly(): void
    {
        self::assertCount(1, (new DarkModeLinter())->lint(self::email('<td style="background-color:#ffffff"><div class="lp-dark-only" style="display:none"><p class="lp-text" style="color:#222">Good night</p></div></td>')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideReadable(): iterable
    {
        yield 'a dark background of its own' => ['<td class="night" style="background-color:#eef2ff"><p class="lp-text" style="color:#222222">Text</p></td>'];
        yield 'a text that keeps its color' => ['<td style="background-color:#eef2ff"><p style="color:#222222">Text</p></td>'];
        yield 'pale in the light mode too: the design' => ['<td style="background-color:#ffffff"><p style="color:#eeeeee">Text</p></td>'];
        yield 'on an image, not known' => ['<td style="background-color:#ffffff;background-image:url(a.png)"><p class="lp-text" style="color:#222222">Text</p></td>'];
        yield 'hidden in the dark mode' => ['<td style="background-color:#ffffff"><div class="lp-light-only"><p class="lp-text" style="color:#222222">Text</p></div></td>'];
        yield 'a preview text' => ['<td style="background-color:#ffffff"><div style="display:none"><p class="lp-text" style="color:#222222">Text</p></div></td>'];
        yield 'a decoration' => ['<td style="background-color:#ffffff"><p class="lp-text" style="color:#222222">·</p></td>'];
    }

    #[DataProvider('provideReadable')]
    public function testReadable(string $cell): void
    {
        self::assertSame([], (new DarkModeLinter())->lint(self::email($cell)));
    }

    public function testNoDarkMode(): void
    {
        self::assertSame([], (new DarkModeLinter())->lint('<html><body><p>Text</p></body></html>'));
        // The rules for phones are not the ones of every screen
        self::assertSame([], (new DarkModeLinter())->lint('<html><head><style>@media (prefers-color-scheme: dark) and (max-width: 600px) { p { color: #ffffff !important } }</style></head><body style="background-color:#ffffff"><p style="color:#000000">Text</p></body></html>'));
    }

    private static function email(string $cell): string
    {
        return '<html><head><style>'.self::DARK.'</style></head><body style="background-color:#ffffff"><table><tr>'.$cell.'</tr></table></body></html>';
    }
}
