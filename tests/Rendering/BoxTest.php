<?php

namespace Typefoundry\Letterpress\Tests\Rendering;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Component\ComponentAttributes;
use Typefoundry\Letterpress\Components\Main\Section;
use Typefoundry\Letterpress\Components\Main\Text;
use Typefoundry\Letterpress\Inspection\Lint\WarningCollector;
use Typefoundry\Letterpress\Rendering\Box;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Syntax\DataEscaper;
use Typefoundry\Letterpress\Theme\Theme;

final class BoxTest extends TestCase
{
    public function testBorder(): void
    {
        $theme = new Theme();

        // true: 1px of the border token
        self::assertSame(['width' => 1, 'style' => 'solid', 'color' => '#e4e4e7', 'token' => 'border'], Box::border($theme, true));
        self::assertSame(['width' => 1, 'style' => 'solid', 'color' => '#4f46e5', 'token' => 'primary'], Box::border($theme, 'primary'));
        self::assertSame(['width' => 2, 'style' => 'dashed', 'color' => '#e4e4e7', 'token' => 'border'], Box::border($theme, '2 dashed border'));
        self::assertSame(['width' => 3, 'style' => 'dotted', 'color' => '#cccccc', 'token' => ''], Box::border($theme, '3px dotted #cccccc'));
        self::assertSame(['width' => 1, 'style' => 'solid', 'color' => '#ccc', 'token' => ''], Box::border($theme, '#ccc'));
        foreach ([null, false, '', '0', 0, 'none'] as $none) {
            self::assertNull(Box::border($theme, $none));
        }

        // Both sides: what the content has not
        self::assertSame(4, Box::borderX($theme, '2 solid'));
        self::assertSame(0, Box::borderX($theme, ''));
    }

    public function testRadius(): void
    {
        $theme = new Theme();

        self::assertSame('12px', Box::radius($theme, '12'));
        self::assertSame('12px', Box::radius($theme, 12));
        self::assertSame('12px', Box::radius($theme, '12px'));
        // A token of the spacing
        self::assertSame('16px', Box::radius($theme, 'md'));
        self::assertSame('9999px', Box::radius($theme, 'full'));
        self::assertSame('', Box::radius($theme, ''));
        self::assertSame('', Box::radius($theme, '0'));
        self::assertSame('', Box::radius($theme, 0));
    }

    public function testDarkClasses(): void
    {
        $theme = new Theme(colors: ['soft' => '#eef2ff'], darkColors: ['soft' => '#1E1B4B']);

        self::assertSame('lp-dbg-000000', Box::darkClass('bg', $theme, '#000000'));
        self::assertSame('lp-dc-fff', Box::darkClass('color', $theme, '#FFF'));
        // A token: its dark color, or its color without one
        self::assertSame('lp-dbc-1e1b4b', Box::darkClass('border', $theme, 'soft'));
        self::assertSame('lp-dbg-4f46e5', Box::darkClass('bg', $theme, 'primary'));
        // Not a hex color: no class
        self::assertSame('', Box::darkClass('bg', $theme, 'red'));
        self::assertSame('', Box::darkClass('bg', $theme, ''));

        self::assertSame('lp-ma-center', Box::mobileAlignClass('center'));
        self::assertSame('', Box::mobileAlignClass('justify'));
    }

    public function testCell(): void
    {
        $section = new Section();
        $section->padding = '16 24';
        $section->mobilePadding = 'sm';
        $section->background = 'surface';
        $section->darkBackground = '#000000';
        $section->color = 'muted';
        $section->darkColor = '#eeeeee';
        $section->border = '2 dashed primary';
        $section->darkBorder = '#333333';
        $section->radius = 'full';
        $section->align = 'center';
        $section->mobileAlign = 'left';
        $section->valign = 'top';

        $cell = Box::cell($this->context(['class' => 'mine', 'style' => 'font-weight: bold;', 'id' => 'x']), $section, ['lp-section-cell'], 'height: 10px;');

        self::assertSame(
            ' class="lp-section-cell lp-mp-8 lp-dbg-000000 lp-dc-eeeeee lp-dbc-333333 lp-ma-left mine"'
            .' bgcolor="#ffffff" align="center" valign="top"'
            .' style="height: 10px; padding: 16px 24px; background-color: #ffffff; color: #666670; border: 2px dashed #4f46e5;'
            .' border-radius: 9999px; text-align: center; vertical-align: top; font-weight: bold;"',
            $cell,
        );
        // id, data-*: on the table around the cell
        self::assertSame(['id' => 'x'], Box::outerAttributes($this->context(['class' => 'mine', 'style' => 'a: b', 'id' => 'x']))->all());
    }

    public function testCellWithoutProps(): void
    {
        self::assertSame(' class="lp-section-cell"', Box::cell($this->context(), new Section(), ['lp-section-cell']));

        // The padding elsewhere (Background: on its content)
        $section = new Section();
        $section->padding = 8;
        $section->mobilePadding = 4;
        // padding: 0 inline, so that a class with a padding (.cover) does not give it to the cell too
        self::assertSame(' class="lp-section-cell" style="padding: 0;"', Box::cell($this->context(), $section, ['lp-section-cell'], padding: false));
    }

    public function testTheTextTakesTheColorOfTheBox(): void
    {
        $theme = new Theme(darkColors: ['muted' => '#a1a1aa']);
        $inherited = [RenderContext::COLOR => ['color' => 'muted', 'dark' => '#ffffff']];

        self::assertSame(
            ['style' => 'color: #666670;', 'class' => 'lp-color-muted lp-dc-ffffff'],
            Box::text($this->context([], $inherited, $theme), '', ''),
        );
        // Its own color wins
        self::assertSame(
            ['style' => 'color: #4f46e5; text-align: right;', 'class' => 'lp-ma-center'],
            Box::text($this->context([], $inherited, $theme), 'primary', '', 'right', 'center'),
        );
        // A class that gives a color by the CSS of the framework wins too, whatever its name; a class of the size not
        $framework = static fn (string $class): ?array => match ($class) {
            'text-primary' => ['', 'color: #4f46e5'],
            'text-white/80' => ['', 'color: #ffffffcc'],
            'ink' => ['', 'font-weight: 600; color: #7c2d12'],
            'text-lg' => ['', 'font-size: 18px'],
            default => null,
        };
        foreach (['text-primary', 'text-white/80', 'ink'] as $class) {
            self::assertSame(['style' => '', 'class' => ''], Box::text($this->context(['class' => $class], $inherited, $theme, $framework), '', ''));
        }
        self::assertSame('color: #666670;', Box::text($this->context(['class' => 'text-lg'], $inherited, $theme, $framework), '', '')['style']);
        // Without a framework a class has no CSS: the text takes the color of the box
        self::assertSame('color: #666670;', Box::text($this->context(['class' => 'text-primary'], $inherited, $theme), '', '')['style']);
    }

    public function testChildrenGetTheColor(): void
    {
        $section = new Section();
        $section->color = 'primary';
        $section->darkColor = '#ffffff';

        $layout = null;
        $context = new RenderContext(Section::class, new ComponentAttributes([]), new Theme(), new DataEscaper(), new WarningCollector(), [], static function (array $changes) use (&$layout): string {
            $layout = $changes;

            return '';
        });
        Box::children($context, $section, ['x' => 1]);

        self::assertSame(['x' => 1, RenderContext::COLOR => ['color' => 'primary', 'dark' => '#ffffff']], $layout);

        // A box without a color leaves the one around
        Box::children($context, new Section(), []);
        // @phpstan-ignore staticMethod.impossibleType ($layout is set by reference, in the closure)
        self::assertSame([], $layout);
    }

    /**
     * @param array<string, mixed> $attributes
     * @param array<string, mixed> $layout
     */
    private function context(array $attributes = [], array $layout = [], Theme $theme = new Theme(), ?\Closure $frameworks = null): RenderContext
    {
        return new RenderContext(Text::class, new ComponentAttributes($attributes), $theme, new DataEscaper(), new WarningCollector(), $layout, static fn (): string => '', frameworks: $frameworks);
    }
}
