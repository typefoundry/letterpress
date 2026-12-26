<?php

namespace Typefoundry\Letterpress\Tests\Theme;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Theme\Theme;

final class ThemeTest extends TestCase
{
    public function testColors(): void
    {
        $theme = new Theme(colors: ['primary' => '#16a34a', 'brand' => '#ff0000']);

        self::assertSame('#16a34a', $theme->color('primary'));
        self::assertSame('#ff0000', $theme->color('brand'));
        // The defaults stay
        self::assertSame('#ffffff', $theme->color('on-primary'));
        // Not a token: as it is
        self::assertSame('#123456', $theme->color('#123456'));
    }

    public function testCss(): void
    {
        $css = (new Theme(fontFamily: 'Inter, Arial, sans-serif', mobileBreakpoint: 480))->css();

        self::assertStringContainsString('.lp-body-cell { font-family: Inter, Arial, sans-serif;', $css);
        self::assertStringContainsString('@media only screen and (max-width: 480px)', $css);
        self::assertStringContainsString('.lp-container { width: 100% !important; }', $css);
    }

    public function testHeadings(): void
    {
        $css = (new Theme(headingFontFamily: 'Georgia, serif', headings: [1 => ['size' => 32, 'lineHeight' => 40, 'mobileSize' => 26], 2 => ['weight' => 600]]))->css();

        self::assertStringContainsString('.lp-heading { font-family: Georgia, serif;', $css);
        self::assertStringContainsString('.lp-h1 { font-size: 32px; line-height: 40px; font-weight: bold; }', $css);
        self::assertStringContainsString('.lp-h2 { font-size: 22px; line-height: 30px; font-weight: 600; }', $css);
        // On phones, the line height in proportion
        self::assertStringContainsString('.lp-h1 { font-size: 26px !important; line-height: 33px !important; }', $css);
    }

    public function testSpacing(): void
    {
        $theme = new Theme(spacing: ['gutter' => 20]);

        self::assertSame('16', $theme->space('md'));
        self::assertSame('8 20', $theme->space('sm gutter'));
        self::assertSame('12px 4', $theme->space('12px 4'));
        self::assertStringContainsString('--spacing-md: 16px;', $theme->tailwindTheme());
    }

    public function testDarkMode(): void
    {
        // Without dark colors: the rules of <DarkOnly> and <LightOnly> alone, when the e-mail has them
        self::assertSame('', (new Theme())->darkCss('<p>Hi</p>'));
        self::assertStringContainsString('[data-ogsc] .lp-dark-only { display: table !important;', (new Theme())->darkCss('<div class="lp-dark-only">Hi</div>'));
        self::assertStringNotContainsString('lp-bg-', (new Theme())->darkCss());

        $theme = new Theme(darkColors: ['background' => '#000000', 'surface' => '#111111', 'text' => '#eeeeee']);
        self::assertSame('lp-bg-surface', $theme->colorClass('bg', 'surface'));
        // No dark color, not a token: nothing to switch
        self::assertSame('', $theme->colorClass('bg', 'primary'));
        self::assertSame('', $theme->colorClass('bg', '#ffffff'));

        $css = $theme->darkCss('<td class="lp-bg-surface">');
        self::assertStringContainsString('@media (prefers-color-scheme: dark)', $css);
        self::assertStringContainsString('.lp-bg-surface { background-color: #111111 !important; }', $css);
        self::assertStringContainsString('[data-ogsb] .lp-bg-surface { background-color: #111111 !important; }', $css);
        self::assertStringContainsString('[data-ogsc] .lp-page-color { color: #eeeeee !important; }', $css);
        // The new Outlook drops a rule with :not(), the light text would be on the light page
        self::assertStringNotContainsString(':not(', $css);
        // Only the classes of the HTML
        self::assertStringNotContainsString('.lp-bg-background', $css);

        // The utilities of Tailwind of a token switch as the classes of the components
        $theme = new Theme(colors: ['soft' => '#eef2ff'], darkColors: ['soft' => '#1e1b4b', 'primary' => '#818cf8']);
        $css = $theme->darkCss('<td class="lp-bg-soft"><div class="rounded-xl bg-soft"><span class="text-primary border-primary">');
        self::assertStringContainsString('.lp-bg-soft, .bg-soft { background-color: #1e1b4b !important; }', $css);
        self::assertStringContainsString('[data-ogsb] .lp-bg-soft, [data-ogsb] .bg-soft { background-color: #1e1b4b !important; }', $css);
        self::assertStringContainsString('.text-primary { color: #818cf8 !important; }', $css);
        self::assertStringContainsString('[data-ogsc] .border-primary { border-color: #818cf8 !important; }', $css);
        self::assertStringNotContainsString('.bg-primary', $css);
        self::assertStringNotContainsString('.lp-color-primary', $css);
    }

    public function testFonts(): void
    {
        $css = (new Theme(fontFamily: 'Inter, Arial, sans-serif', fonts: [['family' => 'Inter', 'url' => 'https://a.test/inter.woff', 'weight' => 700]]))->fontFaceCss();

        self::assertSame(
            "@font-face { font-family: 'Inter'; font-style: normal; font-weight: 700; mso-font-alt: 'Arial'; src: url(https://a.test/inter.woff) format('woff'); }",
            $css,
        );
    }

    public function testTailwindTheme(): void
    {
        $tailwind = (new Theme(colors: ['primary' => '#16a34a']))->tailwindTheme();

        self::assertStringStartsWith('@theme {', $tailwind);
        self::assertStringContainsString('--color-primary: #16a34a;', $tailwind);
        self::assertStringContainsString('--font-sans: Helvetica, Arial, sans-serif;', $tailwind);
        self::assertStringContainsString('--container-email: 600px;', $tailwind);
    }

    public function testWordGetsTheFontOfWindowsOfTheListOfEachWebFont(): void
    {
        $sans = "Jost, Futura, 'Helvetica Neue', Arial, sans-serif";

        // The headings by their own list, a font only a Mac has skipped
        self::assertSame('Georgia', Theme::windowsFont('Playfair Display', "'Playfair Display', Didot, Georgia, serif", $sans));
        self::assertSame('Arial', Theme::windowsFont('Jost', "'Playfair Display', Didot, Georgia, serif", $sans));
        self::assertSame('Courier New', Theme::windowsFont('JetBrains Mono', '"JetBrains Mono", Menlo, monospace'));
        self::assertSame('Arial', Theme::windowsFont('Other', '', $sans));
    }
}
