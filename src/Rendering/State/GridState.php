<?php

namespace Typefoundry\Letterpress\Rendering\State;

/**
 * The columns of the grid of a <Row> while it is rendered: where each <Column> starts, in the units of the grid
 * (Grid::UNITS), on the desktop and on phones. A column that does not fit the rest of the line starts a new one; a
 * thousandth of the line over is rounding (1/3 three times), not a new line.
 *
 * @internal
 */
final class GridState
{
    private int $position = 0;

    private int $line = 0;

    private int $mobilePosition = 0;

    private int $mobileLine = 0;

    public function __construct(public readonly int $columns = 100000)
    {
    }

    /**
     * Places the next column: span 0 takes the rest of the line (all of a new one).
     *
     * @return array{span: int, offset: int, start: int, line: int, newLine: bool, mobileSpan: int, mobileStart: int, mobileLine: int}
     */
    public function place(mixed $span, mixed $offset = 0, mixed $mobileSpan = 0): array
    {
        $columns = max(1, $this->columns);
        $tolerance = intdiv($columns, 1000);
        $offset = max(0, min($columns - 1, (int) $offset));
        $span = (int) $span;

        $newLine = false;
        $rest = $columns - $this->position - $offset;
        if ($this->position > 0 && ($rest <= $tolerance || ($span > 0 && min($columns, $span) > $rest + $tolerance))) {
            $this->position = 0;
            ++$this->line;
            $newLine = true;
            $rest = $columns - $offset;
        }
        $span = $span > 0 ? min($span, $rest) : $rest;
        $start = $this->position;
        $this->position += $offset + $span;

        $mobileSpan = (int) $mobileSpan > 0 ? min($columns, (int) $mobileSpan) : $columns;
        if ($this->mobilePosition > 0 && $this->mobilePosition + $mobileSpan > $columns + $tolerance) {
            $this->mobilePosition = 0;
            ++$this->mobileLine;
        }
        $mobileStart = $this->mobilePosition;
        $this->mobilePosition += $mobileSpan;
        $mobileLine = $this->mobileLine;
        // A full line on phones: the next column goes under it
        if ($this->mobilePosition >= $columns - $tolerance) {
            $this->mobilePosition = 0;
            ++$this->mobileLine;
        }

        return [
            'span' => $span,
            'offset' => $offset,
            'start' => $start,
            'line' => $this->line,
            'newLine' => $newLine,
            'mobileSpan' => $mobileSpan,
            'mobileStart' => $mobileStart,
            'mobileLine' => $mobileLine,
        ];
    }
}
