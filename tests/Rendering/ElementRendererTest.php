<?php

namespace Typefoundry\Letterpress\Tests\Rendering;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Components\Main\Anchor;
use Typefoundry\Letterpress\Components\Main\Body;
use Typefoundry\Letterpress\Components\Main\Column;
use Typefoundry\Letterpress\Components\Main\Container;
use Typefoundry\Letterpress\Components\Main\Head;
use Typefoundry\Letterpress\Components\Main\Heading;
use Typefoundry\Letterpress\Components\Main\Html;
use Typefoundry\Letterpress\Components\Main\Preview;
use Typefoundry\Letterpress\Components\Main\Row;
use Typefoundry\Letterpress\Components\Main\Style;
use Typefoundry\Letterpress\Components\Main\Substitution;
use Typefoundry\Letterpress\Components\Main\Text;
use Typefoundry\Letterpress\Rendering\ElementRenderer;
use Typefoundry\Letterpress\TemplateSyntax;

use function Typefoundry\Letterpress\h;
use function Typefoundry\Letterpress\raw;
use function Typefoundry\Letterpress\trusted;

final class ElementRendererTest extends TestCase
{
    public function testAnEmailWrittenInPhp(): void
    {
        $name = 'Ann {{Balance}}';
        $email = h(Html::class, [],
            // The look is a class of the CSS: the padding of the container counted in the widths of the columns.
            // The CSS is of the template, trusted(): as data its { would be neutralized for the template engine
            h(Head::class, [], h(Style::class, [], trusted('.box { padding: 20px; } .thumb { width: 160px; }'))),
            h(Body::class, [],
                h(Preview::class, [], 'Your order'),
                h(Container::class, ['class' => 'box'],
                    h(Text::class, ['class' => 'lead'], 'Hi, ', h(Substitution::class, ['name' => 'Name']), ' & ', $name, raw('<br>'), '!'),
                    h(Row::class, ['equal' => false],
                        h(Column::class, ['class' => 'thumb'], 'a'),
                        h(Column::class, [], 'b'),
                    ),
                    h(Anchor::class, ['href' => trusted('{{UnsubscribeUrl}}')], 'Unsubscribe'),
                ),
            ),
        );

        $built = (new ElementRenderer())->render($email, TemplateSyntax::SIMPLE);

        // The substitution of the template is kept, the one in the data is not; the strings are escaped, raw() is not
        self::assertStringContainsString('Hi, {{Name}} &amp; Ann &#123;&#123;Balance}}<br>!', $built->html);
        self::assertStringContainsString('class="lp-text lead"', $built->html);
        self::assertStringContainsString('href="{{UnsubscribeUrl}}"', $built->html);
        // The columns of the Row are counted: 560 px, 160 for the first, the rest for the second
        self::assertStringContainsString('max-width: 160px', $built->html);
        self::assertStringContainsString('max-width: 400px', $built->html);
        // Built as every e-mail: inlined, a text version
        self::assertStringContainsString('Hi, {{Name}}', $built->text);
        self::assertSame([], array_filter($built->warnings, static fn ($warning): bool => 'info' !== $warning->level));
    }

    public function testTheGapOfABox(): void
    {
        // The gap is CSS: of a class, a token of the spacing of the theme as a variable
        $html = (new ElementRenderer())->renderHtml(h(Html::class, [], h(Head::class, [], h(Style::class, [], trusted('.stack { gap: var(--spacing-lg); }'))), h(Body::class, [], h(Container::class, ['class' => 'stack'],
            h(Heading::class, [], 'Title'),
            [h(Text::class, [], 'a'), h(Text::class, [], 'b')],
            h(Row::class, [], h(Column::class, [], h(Text::class, [], 'c'), h(Text::class, [], 'd'))),
        ))));

        // Title, a, b, Row: three gaps of 24px; none in the column
        self::assertSame(3, substr_count($html, 'lp-gap'));
        self::assertStringContainsString('height="24"', $html);
    }

    public function testAComponentWithoutPhpNeedsATemplateEngine(): void
    {
        $this->expectException(\LogicException::class);

        (new ElementRenderer())->renderHtml(new \Typefoundry\Letterpress\Rendering\Element(\stdClass::class));
    }

    public function testThePropsAreCheckedAsInATemplate(): void
    {
        // An unknown prop of a built-in component and a string for a bool prop: warnings, as the Twig adapter gives
        $built = (new ElementRenderer())->render(h(Html::class, [], h(Body::class, [], h(Container::class, ['paddng' => 8], h(Row::class, ['stack' => 'no'], h(Column::class, [], 'A'))))));
        $messages = array_map(static fn ($warning): string => $warning->message, $built->warnings);

        self::assertContains('<Container> has no prop "paddng": it is put into the HTML as an attribute', $messages);
        self::assertContains('<Row stack="no">: "no" is a string, the prop takes true or false; it is taken as false', $messages);
    }

    public function testARequiredPropIsNamed(): void
    {
        $this->expectExceptionMessage('E-mail component "Background" requires the "image" prop');

        (new ElementRenderer())->renderHtml(h(\Typefoundry\Letterpress\Components\Main\Background::class, []));
    }
}
