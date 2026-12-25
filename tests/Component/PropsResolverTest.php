<?php

namespace Typefoundry\Letterpress\Tests\Component;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Component\PropsResolver;
use Typefoundry\Letterpress\Infrastructure\Css\Tailwind\TailwindCssProvider;
use Typefoundry\Letterpress\Rendering\Box;
use Typefoundry\Letterpress\Theme\Theme;

final class PropsResolverTest extends TestCase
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
    /** The props of the class of a box, as <Section> has them */
    private const BOX = Box::PROPS;

    /** The props of the class of <Button> */
    private const BUTTON = ['href', 'target', 'width', 'padding', 'background', 'darkBackground', 'color', 'darkColor', 'border', 'darkBorder', 'radius', 'align'];

    /** The props of the class of <Text> */
    private const TEXT = ['color', 'darkColor', 'align', 'mobileAlign'];

    public function testPrefixedNamesAreThePropsOfTheClass(): void
    {
        self::assertSame('mobilePadding', PropsResolver::internalName('mobile:padding'));
        self::assertSame('darkBackground', PropsResolver::internalName('dark:background'));
        self::assertSame('darkSrc', PropsResolver::internalName('dark:src'));
        self::assertSame('padding', PropsResolver::internalName('padding'));
        self::assertSame('data-id', PropsResolver::internalName('data-id'));
        // Not a prefix of the props: as it is
        self::assertSame('hover:color', PropsResolver::internalName('hover:color'));

        self::assertSame('mobile:padding', PropsResolver::templateName('mobilePadding'));
        self::assertSame('dark:src', PropsResolver::templateName('darkSrc'));
        self::assertSame('padding', PropsResolver::templateName('padding'));

        $resolved = PropsResolver::resolve(new Theme(), 'Section', ['mobile:padding' => '16', 'dark:background' => '#000000', 'dark:color' => 'muted'], [], self::BOX, true, null, [], self::tw(new Theme()));
        self::assertSame(['mobilePadding' => '16', 'darkBackground' => '#000000', 'darkColor' => 'muted'], $resolved['props']);
        self::assertSame([], $resolved['warnings']);
    }

    public function testCamelCaseNamesAreWarnedAndDropped(): void
    {
        $resolved = PropsResolver::resolve(new Theme(), 'Section', [
            'mobilePadding' => '16',
            'darkBackground' => '#000',
            'padding' => '8',
        ], [], self::BOX, true, null, [], self::tw(new Theme()));

        self::assertSame(['padding' => '8'], $resolved['props']);
        self::assertSame([
            ['<Section mobilePadding="...">: this prop is written mobile:padding', 'Write mobile:padding.'],
            ['<Section darkBackground="...">: this prop is written dark:background', 'Write dark:background.'],
        ], $resolved['warnings']);
    }

    public function testThemeDefaultsVariantsAndTagProps(): void
    {
        $theme = new Theme(
            components: ['Button' => ['radius' => 999, 'class' => 'btn']],
            variants: ['Button' => ['outline' => ['background' => 'surface', 'class' => 'btn-outline'], 'big' => ['padding' => 'lg']]],
        );

        // The given props win; the classes are joined; an unknown variant is warned
        $resolved = PropsResolver::resolve($theme, 'Button', ['variant' => 'outline big ghost', 'radius' => 0, 'class' => 'mine', 'href' => 'x'], [], self::BUTTON);
        self::assertSame(['radius' => 0, 'class' => 'btn btn-outline mine', 'background' => 'surface', 'padding' => 'lg', 'href' => 'x'], $resolved['props']);
        self::assertSame([['<Button ghost>: the theme has no such variant', 'The variants of <Button>: outline, big.']], $resolved['warnings']);

        // A component without variants keeps its own "variant" prop
        self::assertSame(['variant' => 'a'], PropsResolver::resolve($theme, 'Badge', ['variant' => 'a'], [], ['variant'])['props']);
    }

    public function testBareAttributesAreVariants(): void
    {
        $theme = new Theme(
            variants: [
                '*' => ['muted' => ['color' => 'muted'], 'center' => ['align' => 'center']],
                'Button' => ['outline' => ['background' => 'surface', 'color' => 'primary', 'border' => 'primary'], 'big' => ['padding' => '16 32', 'width' => 'full']],
            ],
        );

        // <Button outline big>: from left to right, the props of the tag over them
        $resolved = PropsResolver::resolve($theme, 'Button', ['outline' => true, 'big' => true, 'color' => 'on-primary'], [], self::BUTTON, true, null, [], self::tw($theme));
        self::assertSame(['background' => 'surface', 'color' => 'on-primary', 'border' => 'primary', 'padding' => '16 32', 'width' => 'full'], $resolved['props']);
        self::assertSame([], $resolved['warnings']);

        // Of every component: <Text muted center>
        $resolved = PropsResolver::resolve($theme, 'Text', ['muted' => true, 'center' => true], [], self::TEXT);
        self::assertSame(['color' => 'muted', 'align' => 'center'], $resolved['props']);

        // An attribute without a value that is a prop of the component stays the prop
        $resolved = PropsResolver::resolve(new Theme(variants: ['Row' => ['reverse' => ['class' => 'x']]]), 'Row', ['reverse' => true], [], ['reverse', 'columns']);
        self::assertSame(['reverse' => true], $resolved['props']);

        // Neither a prop nor a variant: an attribute, for the checker of the props
        $resolved = PropsResolver::resolve($theme, 'Button', ['ghost' => true], [], self::BUTTON, true, null, [], self::tw($theme));
        self::assertSame(['ghost' => true], $resolved['props']);
        self::assertSame([], $resolved['warnings']);
    }

    public function testVariantsOfEveryComponentSkipThePropsItHasNot(): void
    {
        $theme = new Theme(variants: ['*' => ['card' => ['padding' => '20', 'color' => 'muted', 'class' => 'card', 'style' => 'x: y']]]);

        // <Text card>: Text has no padding; the class and the style are of every component
        $resolved = PropsResolver::resolve($theme, 'Text', ['card' => true], [], self::TEXT);
        self::assertSame(['color' => 'muted', 'class' => 'card', 'style' => 'x: y'], $resolved['props']);
        self::assertSame([], $resolved['warnings']);

        // The same for the defaults of the theme for every component
        $theme = new Theme(components: ['*' => ['padding' => '8', 'color' => 'text']]);
        self::assertSame(['color' => 'text'], PropsResolver::resolve($theme, 'Text', [], [], self::TEXT)['props']);
        self::assertSame(['padding' => '8', 'color' => 'text'], PropsResolver::resolve($theme, 'Section', [], [], self::BOX)['props']);
    }

    public function testKeysOfTheThemeMayBePrefixed(): void
    {
        $theme = new Theme(
            components: ['Section' => ['mobile:padding' => '8']],
            variants: ['Section' => ['night' => ['dark:background' => '#000000']]],
        );

        $resolved = PropsResolver::resolve($theme, 'Section', ['night' => true], [], self::BOX, true, null, [], self::tw($theme));
        self::assertSame(['mobilePadding' => '8', 'darkBackground' => '#000000'], $resolved['props']);
    }

    public function testScopedDefaultsAsAString(): void
    {
        $theme = new Theme(variants: [
            'Button' => ['big' => ['padding' => '16 32'], 'outline' => ['background' => 'surface']],
            'Text' => ['muted' => ['color' => 'muted']],
        ]);

        // <Section defaults="Button: big outline; Text: muted">: for the components inside, not for the section
        $section = PropsResolver::resolve($theme, 'Section', ['defaults' => 'Button: big outline; Text: muted', 'padding' => '8'], [], self::BOX, true, null, [], self::tw($theme));
        self::assertSame(['padding' => '8'], $section['props']);
        self::assertSame(['Button' => ['big outline'], 'Text' => ['muted']], $section['scoped']);

        $button = PropsResolver::resolve($theme, 'Button', ['href' => 'x', 'padding' => '4'], $section['scoped'], self::BUTTON, true, null, [], self::tw($theme));
        self::assertSame(['padding' => '4', 'background' => 'surface', 'href' => 'x'], $button['props']);
        // Down the tree: what the box around gave is kept for the components inside the button
        self::assertSame($section['scoped'], $button['scoped']);
        self::assertSame(['color' => 'muted'], PropsResolver::resolve($theme, 'Text', [], $section['scoped'], self::TEXT)['props']);

        // A variant the theme has not
        $resolved = PropsResolver::resolve($theme, 'Text', [], ['Text' => ['shiny']], self::TEXT);
        self::assertSame([], $resolved['props']);
        self::assertSame('defaults="Text: shiny": the theme has no variant "shiny" of <Text>', $resolved['warnings'][0][0]);
    }

    public function testScopedDefaultsAsAnArray(): void
    {
        $theme = new Theme(variants: ['Button' => ['big' => ['padding' => '16 32']]]);

        // :defaults="{Button: 'big', Text: {color: 'muted'}, '*': {align: 'center'}}"
        $section = PropsResolver::resolve($theme, 'Section', ['defaults' => ['Button' => 'big', 'Text' => ['color' => 'muted'], '*' => ['align' => 'center', 'padding' => '4']]], [], self::BOX, true, null, [], self::tw($theme));
        self::assertSame(['Button' => ['big'], 'Text' => [['color' => 'muted']], '*' => [['align' => 'center', 'padding' => '4']]], $section['scoped']);
        // Not for the section itself
        self::assertSame([], $section['props']);

        // '*': only the props the component has; the ones of the component over them
        self::assertSame(['align' => 'center', 'color' => 'muted'], PropsResolver::resolve($theme, 'Text', [], $section['scoped'], self::TEXT)['props']);
        self::assertSame(['align' => 'center', 'padding' => '16 32'], PropsResolver::resolve($theme, 'Button', [], $section['scoped'], self::BUTTON)['props']);

        // A box inside adds its own: the inner one wins
        $inner = PropsResolver::resolve($theme, 'Section', ['defaults' => ['Text' => ['color' => 'primary']]], $section['scoped'], self::BOX, true, null, [], self::tw($theme));
        self::assertSame(['align' => 'center', 'color' => 'primary'], PropsResolver::resolve($theme, 'Text', [], $inner['scoped'], self::TEXT)['props']);
    }

    public function testParseDefaults(): void
    {
        self::assertSame(['Button' => ['big outline'], 'Text' => ['muted'], '*' => ['center']], PropsResolver::parseDefaults(' Button: big outline ;Text:muted; *: center; nothing; Hr: '));
        self::assertSame(['Button' => ['big'], 'Text' => [['color' => 'muted']]], PropsResolver::parseDefaults(['Button' => 'big', 'Text' => ['color' => 'muted'], 'Hr' => 3]));
    }

    public function testTailwindClassesOfABoxAreProps(): void
    {
        $theme = new Theme(colors: ['soft' => '#eef2ff']);

        // class="p-8 mobile:p-4 bg-soft rounded-xl border" == padding="32" mobile:padding="16" background="soft" radius="12" border
        // rounded-t-xl gives the top corners, as rounded-xl did: one radius; bg-indigo-500 of the palette is a color
        // too, by the CSS of Tailwind, and the later class wins
        $resolved = PropsResolver::resolve($theme, 'Section', ['class' => 'p-8 mobile:p-4 bg-soft rounded-xl border font-bold rounded-t-xl bg-indigo-500'], [], self::BOX, true, null, [], self::tw($theme));
        self::assertEquals([
            'background' => '#615fff',
            'radius' => '12',
            'padding' => '32 32 32 32',
            'mobilePadding' => '16 16 16 16',
            'border' => '1 solid border',
            // The other classes stay classes of the cell
            'class' => 'font-bold',
        ], $resolved['props']);
        self::assertEquals([], $resolved['warnings']);

        [$props, $rest] = PropsResolver::fromClasses($theme, 'px-4 py-2 pt-[10px] dark:bg-[#111111] text-white dark:text-soft text-center mobile:text-left rounded-full border-2 border-dashed border-[#cccccc] dark:border-primary x', self::tw($theme));
        self::assertEquals([
            'darkBackground' => '#111111',
            'color' => '#ffffff',
            'darkColor' => 'soft',
            'align' => 'center',
            'mobileAlign' => 'left',
            'radius' => 'full',
            'darkBorder' => 'primary',
            'padding' => '10 16 8 16',
            'border' => '2 dashed #cccccc',
        ], $props);
        self::assertSame('x', $rest);

        // Not of a box: the classes stay as they are
        self::assertSame(['class' => 'p-8 bg-soft'], PropsResolver::resolve($theme, 'Text', ['class' => 'p-8 bg-soft'], [], self::TEXT)['props']);
    }

    public function testMobilePaddingClassesKeepTheOtherSidesOfTheDesktop(): void
    {
        // mobile:px-4 alone: the top and the bottom stay the ones of the desktop
        $resolved = PropsResolver::resolve(new Theme(), 'Section', ['class' => 'px-6 py-10 mobile:px-4'], [], self::BOX, true, null, [], self::tw(new Theme()));
        self::assertSame('40 24 40 24', $resolved['props']['padding']);
        self::assertSame('40 16 40 16', $resolved['props']['mobilePadding']);

        // The same with the padding of the tag
        $resolved = PropsResolver::resolve(new Theme(), 'Section', ['padding' => '12 24', 'class' => 'mobile:py-2'], [], self::BOX, true, null, [], self::tw(new Theme()));
        self::assertSame('8 24 8 24', $resolved['props']['mobilePadding']);

        // On the desktop, the sides a class does not give are 0
        self::assertSame('0 16 0 16', PropsResolver::resolve(new Theme(), 'Section', ['class' => 'px-4'], [], self::BOX, true, null, [], self::tw(new Theme()))['props']['padding']);
    }

    public function testCornersAndUnitsOfTailwind(): void
    {
        $resolved = PropsResolver::resolve(new Theme(), 'Section', ['class' => 'rounded-t-xl rounded-bl-[6px] p-[1.5rem] px-[5%]'], [], self::BOX, true, null, [], self::tw(new Theme()));
        self::assertEquals(['radius' => '12 12 0 6', 'padding' => '24 5% 24 5%'], $resolved['props']);
    }

    public function testTheCssOfTailwindWithTheThemeMakesTheProps(): void
    {
        $theme = new Theme(colors: ['soft' => '#eef2ff']);
        // The @theme and an @utility of the theme count: the props are what Tailwind applies
        $tailwind = (new TailwindCssProvider('@theme { --radius-xl: 20px; } @utility card-pad { padding: 18px 22px; font-weight: 600; }', theme: $theme))->declarationsOf(...);

        $resolved = PropsResolver::resolve($theme, 'Section', ['class' => 'rounded-xl card-pad p-md'], [], self::BOX, true, null, [], $tailwind);
        self::assertSame('20', $resolved['props']['radius']);
        // p-md, a token of the spacing of the theme, is later: it wins; card-pad stays for its font-weight
        self::assertSame('16 16 16 16', $resolved['props']['padding']);
        self::assertSame('card-pad', $resolved['props']['class']);

        // Without Tailwind, a class is a class
        self::assertSame(['class' => 'p-8'], PropsResolver::resolve($theme, 'Section', ['class' => 'p-8'], [], self::BOX, true)['props']);
    }

    public function testATextKeepsTheColorOfItsClasses(): void
    {
        $theme = new Theme();
        self::assertSame(['color' => '#666666'], PropsResolver::classColor($theme, 'text-[rgb(102,102,102)] text-sm', tailwind: self::tw($theme)));
        self::assertSame(['color' => 'muted'], PropsResolver::classColor($theme, 'text-muted', tailwind: self::tw($theme)));
        self::assertSame([], PropsResolver::classColor($theme, 'text-sm font-bold', tailwind: self::tw($theme)));
    }

    public function testAnyCssFrameworkMakesTheProps(): void
    {
        // A framework of the application: its classes on a box are the props, by the CSS it makes of them
        $framework = new class implements \Typefoundry\Letterpress\Css\CssFrameworkInterface {
            public function getCss(string $html): string
            {
                return '';
            }

            public function declarationsOf(string $class): ?array
            {
                return ['box-lg' => ['', 'padding: 24px; border-radius: 12px'], 'm:box-sm' => ['mobile', 'padding: 8px']][$class] ?? null;
            }
        };
        $frameworks = PropsResolver::frameworks([new \stdClass(), $framework]);
        self::assertNotNull($frameworks);

        $resolved = PropsResolver::resolve(new Theme(), 'Section', ['class' => 'box-lg m:box-sm other'], [], self::BOX, true, null, [], $frameworks);
        self::assertEquals(['padding' => '24 24 24 24', 'radius' => '12', 'mobilePadding' => '8 8 8 8', 'class' => 'other'], $resolved['props']);
        self::assertNull(PropsResolver::frameworks([new \stdClass()]));
    }

    public function testClassesOfPropsTheBoxHasNotStayClasses(): void
    {
        // <Button> has no mobile:padding: mobile:p-2 is a class of Tailwind for it
        $resolved = PropsResolver::resolve(new Theme(), 'Button', ['class' => 'px-6 mobile:p-2 font-bold'], [], self::BUTTON, true, null, [], self::tw(new Theme()));
        self::assertSame(['padding' => '0 24 0 24', 'class' => 'mobile:p-2 font-bold'], $resolved['props']);
    }

    public function testTheClassesOfAVariantAreProps(): void
    {
        $theme = new Theme(colors: ['soft' => '#eef2ff'], variants: ['*' => ['card' => ['class' => 'p-5 bg-soft rounded-xl']]]);

        $resolved = PropsResolver::resolve($theme, 'Section', ['card' => true, 'class' => 'shadow'], [], self::BOX, true, null, [], self::tw($theme));
        self::assertEquals(['background' => 'soft', 'radius' => '12', 'padding' => '20 20 20 20', 'class' => 'shadow'], $resolved['props']);
    }

    public function testThePropWinsOverAClassWithAWarning(): void
    {
        $theme = new Theme(colors: ['soft' => '#eef2ff']);

        $resolved = PropsResolver::resolve($theme, 'Section', ['class' => 'bg-soft rounded-xl', 'background' => 'surface', 'radius' => '12'], [], self::BOX, true, null, [], self::tw($theme));
        self::assertSame('surface', $resolved['props']['background']);
        self::assertSame('12', $resolved['props']['radius']);
        self::assertArrayNotHasKey('class', $resolved['props']);
        // The same value twice: no warning
        self::assertSame([
            ['<Section background="surface" class="...">: the prop and a class give it both, the prop wins', 'Keep one of them.'],
        ], $resolved['warnings']);

        $resolved = PropsResolver::resolve($theme, 'Section', ['class' => 'mobile:text-center', 'mobile:align' => 'left'], [], self::BOX, true, null, [], self::tw($theme));
        self::assertSame(['mobileAlign' => 'left'], $resolved['props']);
        self::assertSame('<Section mobile:align="left" class="...">: the prop and a class give it both, the prop wins', $resolved['warnings'][0][0]);
    }

    public function testTheSamePaddingOfAPropAndAClassIsNoConflict(): void
    {
        // p-8 is padding="32": the same padding written twice
        $resolved = PropsResolver::resolve(new Theme(), 'Section', ['class' => 'p-8', 'padding' => '32'], [], self::BOX, true, null, [], self::tw(new Theme()));
        self::assertSame('32', $resolved['props']['padding']);
        self::assertSame([], $resolved['warnings']);

        // In px, as tokens of the spacing, in two values: still the same
        self::assertSame([], PropsResolver::resolve(new Theme(), 'Section', ['class' => 'px-4 py-2 mobile:p-8 rounded-[16px]', 'padding' => '8px md', 'mobile:padding' => 'xl', 'radius' => '16px'], [], self::BOX, true, null, [], self::tw(new Theme()))['warnings']);
        // Another padding: the prop wins, with a warning
        self::assertCount(1, PropsResolver::resolve(new Theme(), 'Section', ['class' => 'p-8', 'padding' => '32 16'], [], self::BOX, true, null, [], self::tw(new Theme()))['warnings']);
    }
}
