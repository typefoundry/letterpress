<?php

namespace Typefoundry\Letterpress\Rendering\State;

/**
 * After the columns of a Row: the sum of their widths is not over the row.
 */
final class RowChecker
{
    /**
     * @param callable(string, string): void $warn a warning: the message and the hint
     */
    public static function check(RowContext $row, mixed $declaredColumns, callable $warn): void
    {
        $state = $row->state;
        $width = $row->width;
        // Each column is rounded down: a pixel each is not a mistake
        if ($state->widest <= $width + $state->widestCount) {
            return;
        }

        $counted = (int) $declaredColumns;
        $warn(
            \sprintf(
                '<Row> is %dpx wide, its %d columns are %dpx together: they do not fit, Outlook and the desktop put them one under another',
                $width,
                $state->count,
                $state->total,
            ),
            $state->count > max(1, $counted)
                ? \sprintf(
                    'The row was given columns="%d": it counts the columns of a loop by itself, remove it.',
                    $state->count,
                )
                : 'Make the widths of the columns smaller: together they must be up to 100% of the row.',
        );
    }
}
