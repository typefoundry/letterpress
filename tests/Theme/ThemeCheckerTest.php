<?php

namespace Typefoundry\Letterpress\Tests\Theme;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Components\Main\Button;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Theme\ThemeChecker;

final class ThemeCheckerTest extends TestCase
{
    public function testCssColors(): void
    {
        foreach (['#fff', '#4f46e5', '#4f46e5cc', 'rgb(1, 2, 3)', 'hsl(240 50% 50%)', 'white', 'Transparent', 'currentColor'] as $color) {
            self::assertTrue(ThemeChecker::isCssColor($color), $color);
        }
        foreach (['primay', '#12', 'oklch(60% 0.2 270)', 'var(--x)', ''] as $value) {
            self::assertFalse(ThemeChecker::isCssColor($value), $value);
        }
        self::assertTrue(ThemeChecker::isHex('#ABCDEF'));
        self::assertFalse(ThemeChecker::isHex('white'));
    }

    public function testOptions(): void
    {
        $errors = ThemeChecker::optionErrors(
            ['primary' => 'oklch(60% 0.2 270)', 'soft' => '#12', 'surface' => '#ffffff'],
            ['surfce' => '#18181b'],
            [7 => ['size' => 10]],
        );

        self::assertCount(4, $errors);
        self::assertStringStartsWith('colors.primary: "oklch(60% 0.2 270)" is not a hex color', $errors[0]);
        self::assertStringStartsWith('colors.soft: "#12"', $errors[1]);
        self::assertSame('dark_colors.surfce: the theme has no color "surfce". Did you mean "surface"?', $errors[2]);
        self::assertSame('headings.7: the levels are 1 to 6', $errors[3]);
        self::assertSame([], ThemeChecker::optionErrors(Theme::DEFAULT_COLORS, ['surface' => '#18181b'], [1 => []]));
    }

    public function testComponents(): void
    {
        $known = ['Button' => Button::class, 'Badge' => null];
        $errors = ThemeChecker::componentErrors(
            ['Buton' => ['radius' => 9], 'Button' => ['raduis' => 9, 'class' => 'x', 'data-track' => 'y'], 'Badge' => ['anything' => 1]],
            ['Button' => ['outline' => ['background' => 'surfce', 'color' => '#4f46e5']]],
            $known,
            Theme::DEFAULT_COLORS,
        );

        self::assertSame([
            'components.Buton: no component <Buton>. Did you mean <Button>?',
            'components.Button.raduis: <Button> has no prop "raduis". Did you mean "radius"?',
            'variants.Button.outline.background: "surfce" is neither a color token of the theme nor a CSS color. Did you mean "surface"?',
        ], $errors);
    }

    public function testColorProp(): void
    {
        $theme = new Theme();

        self::assertSame('"primay" is neither a color token of the theme nor a CSS color. Did you mean "primary"?', ThemeChecker::colorPropError($theme, 'primay'));
        // Tokens, colors, substitutions filled when the e-mail is sent
        foreach (['primary', '#000', 'white', '{{Color}}', '$!{color}', ''] as $value) {
            self::assertSame('', ThemeChecker::colorPropError($theme, $value), $value);
        }
    }

    public function testContrast(): void
    {
        self::assertSame([], ThemeChecker::contrastIssues(new Theme()));

        $issues = ThemeChecker::contrastIssues(new Theme(
            colors: ['muted' => '#a1a1aa', 'on-primary' => '#ffffff', 'primary' => '#a5b4fc'],
            darkColors: ['surface' => '#18181b', 'text' => '#3f3f46'],
        ));
        $found = array_map(static fn (array $issue): string => ($issue['dark'] ? 'dark ' : '').$issue['text'].'/'.$issue['background'].($issue['error'] ? ' error' : ''), $issues);

        self::assertContains('on-primary/primary error', $found);
        self::assertContains('muted/surface error', $found);
        self::assertContains('dark text/surface error', $found);
        // The dark mode: only the pairs it changes
        self::assertNotContains('dark on-primary/primary error', $found);
    }
}
