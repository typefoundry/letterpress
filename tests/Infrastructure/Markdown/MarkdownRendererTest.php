<?php

namespace Typefoundry\Letterpress\Tests\Infrastructure\Markdown;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Infrastructure\Markdown\MarkdownRenderer;
use Typefoundry\Letterpress\TemplateSyntax;

final class MarkdownRendererTest extends TestCase
{
    public function testDedent(): void
    {
        self::assertSame("## Title\n\n    code\nText", MarkdownRenderer::dedent("\n        ## Title\n\n            code\n        Text\n    "));
    }

    public function testRender(): void
    {
        if (!class_exists(\League\CommonMark\CommonMarkConverter::class)) {
            self::markTestSkipped('league/commonmark is not installed');
        }

        $html = (new MarkdownRenderer())->render(
            '
                ## Hello, {{Name}}

                Track it [here]({{TrackingUrl}}) or use `code`.

                ---
            ',
            TemplateSyntax::SIMPLE,
        );

        self::assertStringContainsString('<h2 class="lp-heading lp-h2">Hello, {{Name}}</h2>', $html);
        self::assertStringContainsString('<a class="lp-link" target="_blank" href="{{TrackingUrl}}">here</a>', $html);
        self::assertStringContainsString('<code class="lp-code-inline">code</code>', $html);
        self::assertStringContainsString('<hr class="lp-hr">', $html);
        self::assertStringContainsString('<p class="lp-text">', $html);
    }
}
