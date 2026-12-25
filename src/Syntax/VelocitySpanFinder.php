<?php

namespace Typefoundry\Letterpress\Syntax;

/**
 * Apache Velocity: references ($name, $!name, ${name}, $!{name}, $a.b.c, $a.method(...), $a[0]),
 * directives (#if(...), #{if}(...), #else, #end, #foreach(...), #set(...), ...), comments (## ..., #* ... *#)
 * and unparsed content (#[[ ... ]]#).
 *
 * Only the known directives are taken, so "#fff" or href="#top" stay HTML; "$" not followed by a letter
 * ("$100") is not a reference.
 */
final class VelocitySpanFinder implements SpanFinderInterface
{
    /** Directives with arguments in parentheses */
    private const WITH_ARGUMENTS = ['set', 'if', 'elseif', 'foreach', 'include', 'parse', 'evaluate', 'define', 'macro'];
    private const WITHOUT_ARGUMENTS = ['else', 'end', 'stop', 'break'];

    private const DIRECTIVE_PATTERN = '/\G#(\{)?([a-z]+)(\})?/';
    private const REFERENCE_PATTERN = '/\G\$!?(\{)?[a-zA-Z][a-zA-Z0-9_]*/';
    private const IDENTIFIER_PATTERN = '/\G\.[a-zA-Z][a-zA-Z0-9_]*/';

    public function find(string $html): array
    {
        $spans = [];
        $length = \strlen($html);
        $offset = 0;

        while ($offset < $length) {
            $next = strcspn($html, '#$', $offset) + $offset;
            if ($next >= $length) {
                break;
            }

            $span = '#' === $html[$next] ? $this->directive($html, $next) : $this->reference($html, $next);
            if (null === $span) {
                $offset = $next + 1;

                continue;
            }
            $spans[] = $span;
            $offset = $span->offset + $span->length;
        }

        return $spans;
    }

    private function directive(string $html, int $offset): ?SyntaxSpan
    {
        foreach (['#[[' => ']]#', '#*' => '*#'] as $open => $close) {
            if (substr($html, $offset, \strlen($open)) === $open) {
                $end = strpos($html, $close, $offset + \strlen($open));

                return false === $end ? null : new SyntaxSpan($offset, $end + \strlen($close) - $offset, true);
            }
        }
        if ('##' === substr($html, $offset, 2)) {
            $end = strpos($html, "\n", $offset);

            return new SyntaxSpan($offset, (false === $end ? \strlen($html) : $end) - $offset, true);
        }

        if (1 !== preg_match(self::DIRECTIVE_PATTERN, $html, $m, 0, $offset)) {
            return null;
        }
        [$match, $braceOpen, $name] = [$m[0], $m[1], $m[2]];
        $braceClose = $m[3] ?? '';
        if (('' === $braceOpen) !== ('' === $braceClose)) {
            return null;
        }
        $end = $offset + \strlen($match);

        if (\in_array($name, self::WITHOUT_ARGUMENTS, true)) {
            // "#endif" or "#elsewhere" are not directives
            if ('' === $braceOpen && $end < \strlen($html) && 1 === preg_match('/[a-zA-Z0-9_]/', $html[$end])) {
                return null;
            }

            return new SyntaxSpan($offset, $end - $offset, true);
        }
        if (!\in_array($name, self::WITH_ARGUMENTS, true)) {
            return null;
        }

        $parenthesis = $end + strspn($html, " \t", $end);
        if (($html[$parenthesis] ?? '') !== '(') {
            return null;
        }
        $close = $this->balancedEnd($html, $parenthesis, '(', ')');

        return null === $close ? null : new SyntaxSpan($offset, $close - $offset, true);
    }

    private function reference(string $html, int $offset): ?SyntaxSpan
    {
        if (1 !== preg_match(self::REFERENCE_PATTERN, $html, $m, 0, $offset)) {
            return null;
        }
        $end = $offset + \strlen($m[0]);
        $braced = '' !== ($m[1] ?? '');

        if ($braced) {
            // ${user.name}, $!{list.get(0)}: up to the closing brace
            $close = $this->balancedEnd($html, $offset + strpos($m[0], '{'), '{', '}');

            return null === $close ? null : new SyntaxSpan($offset, $close - $offset, false);
        }

        $length = \strlen($html);
        while ($end < $length) {
            if (1 === preg_match(self::IDENTIFIER_PATTERN, $html, $m, 0, $end)) {
                $end += \strlen($m[0]);
            } elseif ('(' === $html[$end] || '[' === $html[$end]) {
                $close = $this->balancedEnd($html, $end, $html[$end], '(' === $html[$end] ? ')' : ']');
                if (null === $close) {
                    break;
                }
                $end = $close;
            } else {
                break;
            }
        }

        return new SyntaxSpan($offset, $end - $offset, false);
    }

    /**
     * @return int|null the offset after the closing character, quoted strings skipped
     */
    private function balancedEnd(string $html, int $offset, string $open, string $close): ?int
    {
        $depth = 0;
        $quote = null;
        $length = \strlen($html);

        for ($i = $offset; $i < $length; ++$i) {
            $char = $html[$i];
            if (null !== $quote) {
                if ('\\' === $char) {
                    ++$i;
                } elseif ($char === $quote) {
                    $quote = null;
                }
            } elseif ('"' === $char || "'" === $char) {
                $quote = $char;
            } elseif ($char === $open) {
                ++$depth;
            } elseif ($char === $close && 0 === --$depth) {
                return $i + 1;
            }
        }

        return null;
    }
}
