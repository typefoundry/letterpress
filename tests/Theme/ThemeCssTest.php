<?php

namespace Typefoundry\Letterpress\Tests\Theme;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Css\CssClassProps;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Theme\ThemeCss;

final class ThemeCssTest extends TestCase
{
    private const CSS = <<<'CSS'
        /* the shop */
        @theme {
            --color-primary: #4f46e5;
            --color-soft: #eef2ff;
            --font-sans: Inter, Arial, sans-serif;
            --font-heading: Georgia, serif;
            --text-base: 15px; --text-base--line-height: 22px;
            --text-h1: 32px; --text-h1--line-height: 40px; --text-h1--mobile: 26px; --text-h1--font-weight: 800;
            --spacing-gutter: 20px;
            --radius-button: 8px;
            --padding-button: 14px 28px;
            --container-email: 640px;
            --breakpoint-mobile: 480px;
            --font-serif: Georgia, serif;
        }
        @media (prefers-color-scheme: dark) {
            @theme { --color-primary: #818cf8; --color-soft: #1e1b4b; }
            .sheet { border-color: #333333; }
        }
        @font-face { font-family: "Inter"; src: url("https://a.test/inter.woff2") format("woff2"); font-weight: 600; }
        @utility font-15 { font-size: 15px; }
        .sheet { padding: 32px; background-color: var(--color-soft); border-radius: var(--radius-button); }
        @media (max-width: 600px) { .sheet { padding: 16px !important; } }
        CSS;

    public function testTheOptionsTheTailwindAndTheStylesheet(): void
    {
        $css = ThemeCss::parse(self::CSS);

        self::assertSame([
            'colors' => ['primary' => '#4f46e5', 'soft' => '#eef2ff'],
            'font_family' => 'Inter, Arial, sans-serif',
            'heading_font_family' => 'Georgia, serif',
            'font_size' => 15,
            'line_height' => 22,
            'headings' => [1 => ['size' => 32, 'line_height' => 40, 'mobile_size' => 26, 'weight' => 800]],
            'spacing' => ['gutter' => 20],
            'radius' => 8,
            'button_padding' => '14px 28px',
            'container_width' => 640,
            'mobile_breakpoint' => 480,
            'dark_colors' => ['primary' => '#818cf8', 'soft' => '#1e1b4b'],
            'fonts' => [['family' => 'Inter', 'url' => 'https://a.test/inter.woff2', 'weight' => 600, 'format' => 'woff2']],
        ], $css['options']);
        // The @theme with its other variables and the @utility: for Tailwind
        self::assertStringContainsString('--font-serif: Georgia, serif;', $css['tailwind']);
        self::assertStringContainsString('@utility font-15', $css['tailwind']);
        // The rules: of the e-mails, the dark ones in their @media
        self::assertStringContainsString('.sheet {', $css['stylesheet']);
        self::assertStringContainsString("@media (prefers-color-scheme: dark) {\n.sheet { border-color: #333333; }\n}", $css['stylesheet']);
        self::assertStringNotContainsString('@theme', $css['stylesheet']);
    }

    public function testTheColorSchemeIsNoColorToken(): void
    {
        $css = ThemeCss::parse('@theme { --color-primary: #4f46e5; --color-scheme: Light Only; }');

        self::assertSame('light only', $css['options']['color_scheme']);
        self::assertSame(['primary' => '#4f46e5'], $css['options']['colors']);
    }

    public function testAColorSchemeOtherThanTheTwoIsAnError(): void
    {
        $this->expectExceptionMessage('"light dark" or "light only", not "dark"');

        new Theme(colorScheme: 'dark');
    }

    public function testAThemeReplacesTheRulesOfItsParent(): void
    {
        $parent = <<<'CSS'
            /* the parent */
            @font-face { font-family: Inter; src: url(https://e.test/inter.woff2); }
            .sheet { padding: 40px; border: 1px solid #e4e7ec; border-radius: 12px; }
            .card, .tile { padding: 16px; }
            .muted { color: #667085; }
            @media (max-width: 600px) { .sheet { padding: 24px !important; } .muted { font-size: 14px !important; } }
            CSS;
        $theme = <<<'CSS'
            .sheet { padding: 48px; border-radius: 28px; }
            .card,.tile { padding: 24px; }
            @media (max-width:  600px) { .sheet { padding: 32px 22px !important; } }
            CSS;

        $css = ThemeCss::extend($parent, $theme);

        // The rules of the same selector are of the theme: no border of the parent leaks into its .sheet
        self::assertStringNotContainsString('1px solid #e4e7ec', $css);
        self::assertStringNotContainsString('padding: 16px', $css);
        self::assertStringNotContainsString('padding: 24px !important', $css);
        // The others stay: the font, .muted and its phone rule
        self::assertStringContainsString('@font-face { font-family: Inter;', $css);
        self::assertStringContainsString('.muted { color: #667085; }', $css);
        self::assertStringContainsString('.muted { font-size: 14px !important; }', $css);
        self::assertStringEndsWith($theme, $css);
    }

    public function testAThemeOfAFileWithItsImports(): void
    {
        $directory = sys_get_temp_dir().'/theme-css-'.bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory.'/base.css', self::CSS);
        file_put_contents($directory.'/promo.css', '@import "base.css"; @theme { --color-primary: #c2410c; }');
        try {
            $theme = ThemeCss::theme($directory.'/promo.css');
            self::assertSame('#c2410c', $theme->color('primary'));
            self::assertSame('#eef2ff', $theme->color('soft'));
            self::assertSame(['primary' => '#818cf8', 'soft' => '#1e1b4b'], $theme->darkColors);
            self::assertSame(640, $theme->containerWidth);
            self::assertSame(800, (int) $theme->headings[1]['weight']);
            self::assertStringContainsString('.sheet', $theme->stylesheet);
            self::assertCount(2, ThemeCss::read($directory.'/promo.css')['files']);
        } finally {
            @unlink($directory.'/base.css');
            @unlink($directory.'/promo.css');
            @rmdir($directory);
        }
    }

    public function testTheVariablesOfTheTheme(): void
    {
        $theme = new Theme(colors: ['soft' => '#eef2ff'], radius: 8);

        self::assertSame('.a { background: #eef2ff; border-radius: 8px; padding: 16px; margin: 3px; color: var(--x); }', $theme->resolveVariables('.a { background: var(--color-soft); border-radius: var(--radius-button); padding: var(--spacing-md); margin: var(--nope, 3px); color: var(--x); }'));
        // For the props: the token, which switches in the dark mode
        self::assertSame('.a { background: soft; }', $theme->resolveVariables('.a { background: var(--color-soft); }', true));

        $file = tempnam(sys_get_temp_dir(), 'css');
        file_put_contents($file, '.sheet { padding: var(--spacing-xl); background-color: var(--color-soft); border-radius: var(--radius-button); }');
        try {
            self::assertSame(['padding' => '32 32 32 32', 'background' => 'soft', 'radius' => '8'], (new CssClassProps([$file]))->propsOf('sheet', theme: $theme));
        } finally {
            unlink($file);
        }
    }

    public function testAVariableFontKeepsItsRangeOfWeights(): void
    {
        $options = ThemeCss::parse('@font-face { font-family: Inter; src: url(https://e.test/inter.woff2) format("woff2"); font-weight: 100  900; font-style: normal; }')['options'];

        self::assertSame('100 900', $options['fonts'][0]['weight'] ?? null);
        self::assertStringContainsString('font-weight: 100 900;', (new Theme(fonts: $options['fonts']))->fontFaceCss());
    }
}
