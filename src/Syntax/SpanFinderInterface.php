<?php

namespace Typefoundry\Letterpress\Syntax;

interface SpanFinderInterface
{
    /**
     * @return list<SyntaxSpan> in the order of the offsets, not overlapping
     */
    public function find(string $html): array;
}
