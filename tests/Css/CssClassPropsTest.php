<?php

namespace Typefoundry\Letterpress\Tests\Css;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Component\PropsResolver;
use Typefoundry\Letterpress\Css\CssClassProps;
use Typefoundry\Letterpress\Infrastructure\Css\FileCssProvider;
use Typefoundry\Letterpress\Infrastructure\Css\Tailwind\TailwindCssProvider;
use Typefoundry\Letterpress\Theme\Theme;

final class CssClassPropsTest extends TestCase
{
    /** @var array<string, \Closure(string): ?array{0: string, 1: string}> */
    private static array $tailwind = [];

    /**
     * The CSS Tailwind makes of a class, with the theme as its @theme: the Tailwind classes of a box are props by it.
     *
     * @return \Closure(string): ?array{0: string, 1: string}
     */
    private static function tw(Theme $theme): \Closure
    {
        return self::$tailwind[spl_object_hash($theme)] ??= (new TailwindCssProvider(theme: $theme))->declarationsOf(...);
    }

    private static function of(string $css): CssClassProps
    {
        $file = tempnam(sys_get_temp_dir(), 'css');
        file_put_contents($file, $css);
        register_shutdown_function(static fn () => @unlink($file));

        return new CssClassProps([$file]);
    }

    private const CSS = <<<'CSS'
        /* the steps */
        .step-card { padding: 12px 16px; background-color: #eef2ff; border-radius: 12px; border: 1px solid #c7d2fe; font-style: italic; }
        .note, .tip { background: #fef3c7; color: #92400e; text-align: center; vertical-align: middle; }
        .pad { padding-top: 8px; padding-left: 4px; }
        .step-card:hover { background: red; }
        .list .step-card { padding: 99px; }
        td.cell { padding: 1px; }
        .em { font-size: 16px; padding: 1em; border-radius: 4px 8px; }
        .image { background: #fff url('a.png') no-repeat; }
        @media (max-width: 600px) { .step-card { padding: 10px 16px !important; text-align: left; } }
        @media (prefers-color-scheme: dark) { .step-card { background-color: #1e1b4b; color: #e0e7ff; border-color: #312e81; } }
        @media print { .step-card { padding: 0; } }
        CSS;

    public function testTheClassesOfOneSelectorAreProps(): void
    {
        $css = self::of(self::CSS);
        $classes = [];
        foreach (['step-card', 'note', 'tip', 'pad', 'em', 'image', 'cell'] as $name) {
            $props = $css->propsOf($name);
            if ([] !== $props) {
                $classes[$name] = $props;
            }
        }

        self::assertSame([
            'padding' => '12 16 12 16',
            'background' => '#eef2ff',
            'border' => '1 solid #c7d2fe',
            'radius' => '12',
            'mobilePadding' => '10 16 10 16',
            'mobileAlign' => 'left',
            'darkBackground' => '#1e1b4b',
            'darkColor' => '#e0e7ff',
            'darkBorder' => '#312e81',
        ], $classes['step-card']);
        self::assertSame(['background' => '#fef3c7', 'color' => '#92400e', 'align' => 'center', 'valign' => 'middle'], $classes['note']);
        self::assertSame($classes['note'], $classes['tip']);
        self::assertSame(['padding' => '8 0 0 4'], $classes['pad']);
        // em of the font size, several corners
        self::assertSame(['padding' => '16 16 16 16', 'radius' => '4 8 4 8'], $classes['em']);
        // An image: left to the inliner
        self::assertArrayNotHasKey('image', $classes);
        // td.cell: of a box, whose class is on a td
        self::assertSame(['padding' => '1 1 1 1'], $classes['cell']);
    }

    public function testCompoundSelectorsUnitsAndCorners(): void
    {
        $css = self::of(<<<'CSS'
            .card { padding: 12px; border-radius: 16px 16px 0 0; }
            .list .card { padding: 30px; }
            .list > .child { padding: 1.5rem 5%; }
            a.cta { padding: calc(10px + 1rem); }
            body .framed { border-top-left-radius: 8px; }
            div .card { padding: 99px; }
            .card + .card, .card:hover, #id .card, [data-x] .card { padding: 77px; }
            .vw { padding: 10px; }
            .wrap .vw { padding: 3vw; }
            .mpct { padding: 8px; }
            @media (max-width: 600px) { .mpct { padding: 5% !important; } .list .card { padding: 20px; } }
            CSS);

        self::assertSame(['padding' => '12 12 12 12', 'radius' => '16 16 0 0'], $css->propsOf('card'));
        // More specific, whatever the order of the ancestors around
        self::assertSame('30 30 30 30', $css->propsOf('card', ['x', 'list', 'y'])['padding']);
        self::assertSame('20 20 20 20', $css->propsOf('card', ['list'])['mobilePadding']);
        // > is a descendant: the boxes are in tables
        self::assertSame('24 5% 24 5%', $css->propsOf('child', ['list', 'other'])['padding']);
        self::assertSame([], $css->propsOf('child', ['other']));
        // The tag of the element: a for a Button
        self::assertSame('26 26 26 26', $css->propsOf('cta', [], 'a')['padding']);
        self::assertSame([], $css->propsOf('cta'));
        self::assertSame('8 0 0 0', $css->propsOf('framed')['radius']);
        // Not read: the CSS wins, the simpler rule under it gives nothing
        self::assertSame('10 10 10 10', $css->propsOf('vw')['padding']);
        self::assertArrayNotHasKey('padding', $css->propsOf('vw', ['wrap']));
        // % of a phone: left to the CSS of the class
        self::assertSame(['padding' => '8 8 8 8'], $css->propsOf('mpct'));
        self::assertSame(".a .b { }\n.a .b.c { }", CssClassProps::childToDescendant(".a > .b { }\n.a>.b.c { }"));
    }

    public function testPropsOfAClassAttribute(): void
    {
        $css = new CssClassProps([]);
        self::assertSame([], $css->propsOf('step-card'));

        $file = tempnam(sys_get_temp_dir(), 'css');
        file_put_contents($file, self::CSS);
        try {
            $css = CssClassProps::ofProviders([new FileCssProvider([$file])]);
            // A later class wins
            self::assertSame('#fef3c7', $css->propsOf('step-card note')['background']);
            self::assertSame('12 16 12 16', $css->propsOf('step-card note')['padding']);
            self::assertSame([], $css->propsOf('unknown font-bold'));
        } finally {
            unlink($file);
        }
    }

    public function testTheResolverTakesThemOnABoxUnderTheProps(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'css');
        file_put_contents($file, self::CSS);
        try {
            $css = new CssClassProps([$file]);
            $known = ['padding', 'mobilePadding', 'background', 'darkBackground', 'color', 'darkColor', 'border', 'darkBorder', 'radius', 'align', 'mobileAlign', 'valign'];

            $resolved = PropsResolver::resolve(new Theme(), 'Section', ['class' => 'step-card px-8'], [], $known, true, $css, [], self::tw(new Theme()));
            // Tailwind over the stylesheet, the class kept for its other declarations
            self::assertSame('0 32 0 32', $resolved['props']['padding']);
            self::assertSame('#eef2ff', $resolved['props']['background']);
            self::assertSame('step-card', $resolved['props']['class']);

            $resolved = PropsResolver::resolve(new Theme(), 'Section', ['class' => 'step-card', 'padding' => '20'], [], $known, true, $css, [], self::tw(new Theme()));
            self::assertSame('20', $resolved['props']['padding']);
            self::assertCount(1, $resolved['warnings']);

            // Not a box: the class alone
            $resolved = PropsResolver::resolve(new Theme(), 'Text', ['class' => 'step-card'], [], ['color'], false, $css);
            self::assertSame(['class' => 'step-card'], $resolved['props']);
        } finally {
            unlink($file);
        }
    }
}
