<?php

namespace Typefoundry\Letterpress\Syntax;

/**
 * {{ ... }} of simple and Liquid, nested ones included ({{Name|{{Fallback}}}}), and {% ... %} of Liquid
 * with the bodies of {% raw %} and {% comment %}, which are kept whole.
 */
final readonly class CurlySpanFinder implements SpanFinderInterface
{
    private const RAW_BLOCK_PATTERN = '/\G\{%-?\s*(raw|comment)\s*-?%\}.*?\{%-?\s*end\1\s*-?%\}/s';

    public function __construct(
        private bool $withBlocks,
    ) {
    }

    public static function simple(): self
    {
        return new self(false);
    }

    public static function liquid(): self
    {
        return new self(true);
    }

    public function find(string $html): array
    {
        $spans = [];
        $length = \strlen($html);
        $offset = 0;

        while (false !== ($offset = strpos($html, '{', $offset)) && $offset < $length - 1) {
            $next = $html[$offset + 1];

            if ('{' === $next) {
                $end = $this->variableEnd($html, $offset);
                if (null === $end) {
                    $offset += 2;

                    continue;
                }
                $spans[] = new SyntaxSpan($offset, $end - $offset, false);
                $offset = $end;
            } elseif ('%' === $next && $this->withBlocks) {
                if (1 === preg_match(self::RAW_BLOCK_PATTERN, $html, $m, 0, $offset)) {
                    $end = $offset + \strlen($m[0]);
                } else {
                    $close = strpos($html, '%}', $offset + 2);
                    if (false === $close) {
                        break;
                    }
                    $end = $close + 2;
                }
                $spans[] = new SyntaxSpan($offset, $end - $offset, true);
                $offset = $end;
            } else {
                ++$offset;
            }
        }

        return $spans;
    }

    /**
     * @return int|null the offset after the matching "}}", null when it is not closed
     */
    private function variableEnd(string $html, int $offset): ?int
    {
        $depth = 0;
        $length = \strlen($html);

        while ($offset < $length - 1) {
            $pair = $html[$offset].$html[$offset + 1];
            if ('{{' === $pair) {
                ++$depth;
                $offset += 2;
            } elseif ('}}' === $pair) {
                $offset += 2;
                if (0 === --$depth) {
                    return $offset;
                }
            } else {
                ++$offset;
            }
        }

        return null;
    }
}
