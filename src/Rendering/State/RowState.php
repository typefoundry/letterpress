<?php

namespace Typefoundry\Letterpress\Rendering\State;

/**
 * The columns of a <Row> while it is rendered: each <Column> adds its width, the row checks the sum.
 * The columns made by {% for %} or under {% if %} are counted by the row in a probe, with their widths (sizes).
 * A row that wraps its columns (Grid) starts a new line: the widest line is checked, not the sum of all of them.
 *
 * @internal
 */
final class RowState
{
    public int $count = 0;

    public int $total = 0;

    /** @var list<array{0: string, 1: string, 2: string}> the width, the margin-left and the width on phones of each column, of the CSS; '' without one */
    public array $sizes = [];

    /** A column of the row has a width of its own: the ones without one take the rest after it */
    public bool $sized = false;

    /** The widest line of the columns: the total without a new line */
    public int $widest = 0;

    /** The columns of the current line */
    public int $lineCount = 0;

    /** The most columns in a line */
    public int $widestCount = 0;

    /** @var list<int> the width of the columns of each line */
    public array $lines = [0];

    private int $line = 0;

    public function add(int $width): string
    {
        ++$this->count;
        $this->total += $width;
        $this->line += $width;
        $this->lines[\count($this->lines) - 1] += $width;
        ++$this->lineCount;
        if ($this->line > $this->widest) {
            $this->widest = $this->line;
            $this->widestCount = $this->lineCount;
        }

        return '';
    }

    /** The next columns go under the previous ones */
    public function newLine(): string
    {
        $this->line = 0;
        $this->lineCount = 0;
        $this->lines[] = 0;

        return '';
    }
}
