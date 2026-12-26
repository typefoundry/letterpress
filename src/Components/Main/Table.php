<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;

/**
 * <Table :head="['Item', 'Qty', 'Price']" :rows="rows" :foot="[['Total', '', total]]" :align="['left', 'center', 'right']" striped />.
 *
 * A table of data, not of the layout: <th scope="col"> in <thead>, no role="presentation", so a screen reader
 * reads it as a table. The cells are data (escaped); raw('<b>…</b>') for HTML. Without rows, the content between
 * the tags goes into the table as it is: your own <tr> and <td>.
 * - align: of each column ['left', 'right'], or one for all; numbers read best on the right;
 * - widths: of each column, ['50%', '', '80'];
 * - striped: every other row on the background color; bordered: a border around the table and between the columns;
 *   nolines: no lines between the rows;
 * - cards: on phones each row becomes a card, a cell a line with the name of its column: for tables of 3+ columns;
 *   the empty cells are left out, the rows of the foot stay lines, the name on the left and the value on the right;
 * - caption: a line above it. The look is CSS: the theme gives .lp-table td, th { padding: 8px 12px } and the
 *   colors of the head; a class of the table changes them, .facts td { padding: 6px 0 }.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Table')]
final class Table implements RendersHtml
{
    /** @var array<mixed> The names of the columns (a hash of the template too: its values) */
    public array $head = [];

    /** @var array<array<mixed>> The rows of the data: a list of cells each */
    public array $rows = [];

    /** @var array<array<mixed>> The rows under the data: totals, in bold */
    public array $foot = [];

    /** @var list<string>|string Of each column, or one for all: left | center | right */
    public array|string $align = 'left';

    /** @var list<int|string> Of each column: "50%", "120", '' */
    public array $widths = [];

    /** Every other row on the surface color */
    public bool $striped = false;

    /** Lines between the rows */
    public bool $lines = true;

    /** A border around the table and between the columns too */
    public bool $bordered = false;

    /** On phones each row is a card, each cell a line with the name of its column */
    public bool $cards = false;

    /** A line above the table, for a screen reader too */
    public string $caption = '';

    public function render(RenderContext $context): string
    {
        $e = $context->e(...);
        $a = $context->attributes();
        $t = $context->theme();

        $border = $t->color('border');
        // The tokens switch in the dark mode by their classes: the lines, the head, the stripes, the foot
        $borderClass = $this->lines || $this->bordered ? $t->colorClass('border', 'border') : '';
        $columns = max(\count($this->head), ...array_map(static fn (mixed $row): int => \count((array) $row), [[], ...$this->rows, ...$this->foot]));
        $align = fn (int $index): string => \is_array($this->align) ? (string) ($this->align[$index] ?? 'left') : $this->align;
        // The layout of a cell; its look (padding, size, colors) is the CSS of the theme and of the classes
        $cellStyle = function (int $index, bool $first) use ($border, $align): string {
            return 'text-align: '.$align($index).'; vertical-align: top;'
                .($this->lines && !$first ? ' border-top: 1px solid '.$border.';' : '')
                .($this->bordered && $index > 0 ? ' border-left: 1px solid '.$border.';' : '');
        };
        $width = fn (int $index): string => '' !== (string) ($this->widths[$index] ?? '') ? ' width="'.$e(strtr((string) $this->widths[$index], ['px' => ''])).'"' : '';
        $label = fn (int $index): string => $this->cards && isset($this->head[$index]) && '' !== (string) $this->head[$index]
            ? '<span class="lp-table-label" style="display: none; mso-hide: all; font-size: 0; font-weight: bold;">'.$e($this->head[$index]).': </span>'
            : '';

        $html = '<table '.$a->defaults([
            'width' => '100%',
            'border' => '0',
            'cellpadding' => '0',
            'cellspacing' => '0',
            'class' => RenderContext::classes(['lp-table', $this->cards ? 'lp-table-cards' : '', $this->bordered ? $borderClass : '']),
            'style' => 'border-collapse: collapse;'.($this->bordered ? ' border: 1px solid '.$border.';' : ''),
        ]).'>'."\n";
        if ('' !== $this->caption) {
            $html .= '    <caption'.self::classAttribute($t->colorClass('color', 'heading')).'>'.$e($this->caption).'</caption>'."\n";
        }

        if ([] !== $this->head) {
            $html .= '    <thead class="lp-table-head">'."\n".'        <tr>';
            foreach (array_values($this->head) as $index => $cell) {
                $html .= '<th scope="col"'.self::classAttribute($t->colorClass('bg', 'background'), $t->colorClass('color', 'heading'), $borderClass).$width($index).' style="'.$cellStyle($index, true).'">'.$e($cell).'</th>';
            }
            $html .= '</tr>'."\n".'    </thead>'."\n";
        }

        if ([] !== $this->rows) {
            $surface = $t->color('surface') === $t->color('background') ? '' : $t->color('background');
            $html .= '    <tbody>'."\n";
            foreach (array_values($this->rows) as $number => $row) {
                $stripe = $this->striped && 1 === $number % 2 && '' !== $surface;
                $html .= '        <tr class="'.$e(RenderContext::classes(['lp-table-row', $stripe ? $t->colorClass('bg', 'background') : ''])).'"'.($stripe ? ' bgcolor="'.$e($surface).'" style="background-color: '.$e($surface).';"' : '').'>';
                $row = array_values((array) $row);
                for ($index = 0; $index < $columns; ++$index) {
                    $empty = '' === trim((string) ($row[$index] ?? ''));
                    $html .= '<td'.self::classAttribute($borderClass, $this->cards && $empty ? 'lp-table-empty' : '').([] === $this->head ? $width($index) : '').' style="'.$cellStyle($index, 0 === $number && [] === $this->head).'">'.($empty ? '' : $label($index)).$e($row[$index] ?? '').'</td>';
                }
                $html .= '</tr>'."\n";
            }
            $html .= '    </tbody>'."\n";
        } else {
            $html .= $context->children();
        }

        if ([] !== $this->foot) {
            $html .= '    <tfoot class="lp-table-foot">'."\n";
            foreach (array_values($this->foot) as $number => $row) {
                $html .= '        <tr>';
                $row = array_values((array) $row);
                for ($index = 0; $index < $columns; ++$index) {
                    $empty = '' === trim((string) ($row[$index] ?? ''));
                    $html .= '<td'.self::classAttribute($t->colorClass('color', 'heading'), $borderClass, $this->cards && $empty ? 'lp-table-empty' : '').' style="'.($this->lines && 0 === $number ? str_replace('border-top: 1px', 'border-top: 2px', $cellStyle($index, false)) : $cellStyle($index, false)).'">'.$e($row[$index] ?? '').'</td>';
                }
                $html .= '</tr>'."\n";
            }
            $html .= '    </tfoot>'."\n";
        }

        if ($this->cards && [] === $this->head) {
            $context->warn('<Table cards> without head: the cells on phones have no names', 'Give :head="[…]" with the names of the columns.');
        }

        return $html.'</table>';
    }

    /**
     * ' class="lp-bg-background lp-border-border"', or nothing without a class.
     */
    private static function classAttribute(string ...$classes): string
    {
        $class = RenderContext::classes($classes);

        return '' !== $class ? ' class="'.htmlspecialchars($class, \ENT_QUOTES).'"' : '';
    }
}
