<?php

namespace Typefoundry\Letterpress\Rendering\State;

/**
 * What a <Row> (or the row of a <Grid>) gives its columns: its width, how they share it, how they go on phones, and
 * the state that sums their widths.
 *
 * @internal
 */
final readonly class RowContext
{
    /**
     * @param int      $width     of the row, px
     * @param int      $columns   how many columns share the width when they have none
     * @param int|null $autoWidth the width of a column without one: what the columns with one leave, shared
     * @param bool     $stack     one under another on phones
     * @param bool     $reverse   from right to left on the desktop
     */
    public function __construct(
        public int $width,
        public int $columns = 1,
        public ?int $autoWidth = null,
        public bool $stack = true,
        public bool $reverse = false,
        public bool $equal = false,
        public RowState $state = new RowState(),
        /** Some columns have a width in px: the ones without a width take the rest, on phones too */
        public bool $fixedColumns = false,
        /** Of the content of the columns without a valign of their own: top | middle | bottom; '' → top */
        public string $valign = '',
    ) {
    }
}
