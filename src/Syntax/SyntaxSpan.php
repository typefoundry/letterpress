<?php

namespace Typefoundry\Letterpress\Syntax;

/**
 * A construction of the sending template engine in the built HTML.
 */
final readonly class SyntaxSpan
{
    public function __construct(
        public int $offset,
        public int $length,
        /** #if(...), {% for %}: may stand between table rows, where only a comment keeps its place */
        public bool $isDirective,
    ) {
    }
}
