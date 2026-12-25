<?php

namespace Typefoundry\Letterpress\Tests\Rendering;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Component\ComponentAttributes;
use Typefoundry\Letterpress\Components\Main\Button;
use Typefoundry\Letterpress\Components\Main\Column;
use Typefoundry\Letterpress\Components\Main\Container;
use Typefoundry\Letterpress\Components\Main\Row;
use Typefoundry\Letterpress\Components\Main\Text;
use Typefoundry\Letterpress\Inspection\Lint\WarningCollector;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;
use Typefoundry\Letterpress\Syntax\DataEscaper;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Theme\Theme;

/**
 * The components write their HTML without a template engine: what an adapter (Twig, Blade) does is to give them
 * their props, their children and the layout around them.
 */
final class RenderContextTest extends TestCase
{
    private WarningCollector $warnings;

    private DataEscaper $escaper;

    protected function setUp(): void
    {
        $this->warnings = new WarningCollector();
        $this->escaper = new DataEscaper();
    }

    public function testTheLayoutGoesDownTheTree(): void
    {
        $html = $this->render(
            $this->node(new Container(), ['padding' => 24], [
                // The number of the columns: the Twig adapter counts the tags, a tree knows its children
                $this->node(new Row(), ['columns' => 2, 'equal' => false], [
                    $this->node(new Column(), [], [$this->node(new Text(), [], ['Left'])]),
                    $this->node(new Column(), [], [$this->node(new Text(), [], ['Right'])]),
                ]),
            ]),
        );

        // 600 - 2 × 24 = 552 for the row, 276 for each of its two columns
        self::assertStringContainsString('<!--[if mso]><table role="presentation" width="552"', $html);
        self::assertSame(2, substr_count($html, 'max-width: 276px;'));
        self::assertStringContainsString('<p class="lp-text">Left</p>', $html);
        self::assertSame([], $this->warnings->flush());
    }

    public function testTheDataIsEscapedForTheTemplateEngineOfTheEmail(): void
    {
        $button = new Button();
        $button->href = 'https://shop.test/?q="{{x}}"';

        $this->escaper->begin(TemplateSyntax::SIMPLE);
        try {
            $html = $this->render($this->node($button, [], ['Buy']));
        } finally {
            $this->escaper->end();
        }

        // HTML-escaped, and "{" of the data is no substitution of the mail service
        self::assertStringContainsString('href="https://shop.test/?q=&quot;'."\u{E07B}\u{E07B}".'x}}&quot;"', $html);
    }

    public function testAColumnOutsideARowIsSaid(): void
    {
        $this->render($this->node(new Column(), [], ['x']));

        self::assertStringContainsString('is not inside <Row>', $this->warnings->flush()[0]->message);
    }

    /**
     * @param array<string, mixed>                                               $attributes
     * @param list<string|array{RendersHtml, array<string, mixed>, list<mixed>}> $children
     *
     * @return array{RendersHtml, array<string, mixed>, list<mixed>}
     */
    private function node(RendersHtml $component, array $attributes, array $children): array
    {
        foreach ($attributes as $name => $value) {
            if (property_exists($component, $name)) {
                $component->$name = $value;
                unset($attributes[$name]);
            }
        }

        return [$component, $attributes, $children];
    }

    /**
     * A template engine in a few lines: the children are rendered when the component asks, with its layout.
     *
     * @param array{RendersHtml, array<string, mixed>, list<mixed>} $node
     * @param array<string, mixed>                                  $layout
     */
    private function render(array $node, array $layout = []): string
    {
        [$component, $attributes, $children] = $node;

        return $component->render(new RenderContext(
            $component::class,
            new ComponentAttributes($attributes),
            new Theme(),
            $this->escaper,
            $this->warnings,
            $layout,
            function (array $changes) use ($children, $layout): string {
                $html = '';
                foreach ($children as $child) {
                    $html .= \is_string($child) ? $child : $this->render($child, [...$layout, ...$changes]);
                }

                return $html;
            },
        ));
    }
}
