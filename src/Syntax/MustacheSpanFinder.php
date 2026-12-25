<?php

namespace Typefoundry\Letterpress\Syntax;

/**
 * The tags of Handlebars and Mustache: {{name}}, {{{html}}}, {{#if x}} {{else}} {{/if}}, {{^vip}}, {{> partial}} and
 * the comments {{! … }}, {{!-- … --}} (kept whole, "}}" may be inside). The tags of a section stand between table rows
 * (#each of the products), they are directives. {{~ ~}} of Handlebars, the whitespace control, is read through.
 */
final readonly class MustacheSpanFinder implements SpanFinderInterface
{
    public function find(string $html): array
    {
        $spans = [];
        $offset = 0;

        while (false !== ($offset = strpos($html, '{{', $offset))) {
            if (str_starts_with(substr($html, $offset, 5), '{{!--')) {
                $close = strpos($html, '--}}', $offset + 5);
                $end = false === $close ? false : $close + 4;
            } elseif ('{{{' === substr($html, $offset, 3)) {
                $close = strpos($html, '}}}', $offset + 3);
                $end = false === $close ? false : $close + 3;
            } else {
                $close = strpos($html, '}}', $offset + 2);
                $end = false === $close ? false : $close + 2;
            }
            if (false === $end) {
                break;
            }

            $inner = ltrim(substr($html, $offset + 2, $end - $offset - 4), "{~ \t\n\r");
            $isDirective = '' !== $inner && (str_contains('#/^!>', $inner[0]) || 1 === preg_match('/^else\b/', $inner));
            $spans[] = new SyntaxSpan($offset, $end - $offset, $isDirective);
            $offset = $end;
        }

        return $spans;
    }
}
