<?php

namespace Typefoundry\Letterpress\Rendering\State;

/**
 * What the grid of a <Row> gives its columns: its units, its width and gutters, the defaults of their box, and the
 * state that places them on the lines.
 *
 * @internal
 */
final readonly class GridContext
{
    /**
     * @param int                                $columns the units of a line (Grid::UNITS)
     * @param int                                $width   of the grid, px
     * @param int                                $gap     between the columns, px
     * @param int                                $rowGap  between the lines, px
     * @param int                                $auto    the units of a column without a width; 0 → the rest of its line
     * @param list<array{box: int, given: bool}> $fixed   the box of each column, px, when some have a width in px
     * @param array<string, mixed>               $box     the props of the box of each column, its class and style
     */
    public function __construct(
        public int $columns,
        public int $width,
        public GridState $state,
        public int $gap = 0,
        public int $rowGap = 0,
        public string $valign = 'top',
        public string $align = '',
        public int $auto = 0,
        public bool $stack = true,
        public bool $reverse = false,
        public bool $divider = false,
        public bool $equal = false,
        public array $fixed = [],
        public array $box = [],
    ) {
    }
}
