<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Rendering\Box;
use Typefoundry\Letterpress\Rendering\BoxComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\State\GridContext;
use Typefoundry\Letterpress\Rendering\State\GridState;
use Typefoundry\Letterpress\Rendering\State\RowChecker;
use Typefoundry\Letterpress\Rendering\State\RowContext;
use Typefoundry\Letterpress\Rendering\TableColumns;

/**
 * The grid of a <Row> whose columns wrap, have room on their left (margin-left), gaps, a divider or a box of the row
 * (Row::renderGrid()), not a component of its own.
 *
 * Each column takes its share of a line, its width of the CSS (w-1/2, width: 58.333%); the columns that do not fit
 * a line go to the next one, in Outlook too; on phones each one is 100% unless its mobile width says otherwise. The
 * gutter is shared so that the content of a column is its share of the content of the line, whatever its place
 * (a half with gap: 24px is a half of the row without 24px). The columns are inline-block with a max-width, Outlook
 * gets a table in px.
 * - gap, rowGap: between the columns and between the lines (px or a token);
 * - align: of the columns narrower than the line and of their text; valign: of their content;
 * - auto: the share of a column without a width, %; 0 → the rest of its line;
 * - :stack="false": the desktop shares on phones too, a table for each line, a cell a column (TableColumns);
 * - reverse: from right to left on the desktop, in the order of the template on phones;
 * - equal: the columns of a line of the same height, their box on the cells of a table for each line (the gaps
 *   empty cells): in every mail client, Outlook included; on phones each one 100% (@media), side by side where
 *   there is no @media;
 * - the props of a box, padding, background, color, border, radius (and their Tailwind classes), and the other
 *   classes: of each column, a <Column> can change them; divider: a line between the columns of a line.
 *
 * @internal
 */
final class Grid implements BoxComponent
{
    /** The units of a line: the share of a column is counted in them, 100000 → a thousandth of a percent */
    public const UNITS = 100000;

    /** Between the columns, px or a token of the spacing of the theme: "24", "md" */
    public int|string $gap = 24;

    /** Between the lines, and between the columns stacked on phones; gap by default */
    public int|string|null $rowGap = null;

    /** Of the content of the columns: top | middle | bottom; a Column can change it */
    public string $valign = 'top';

    /** Of the columns narrower than the line and of the text of the columns: left | center | right */
    public string $align = '';

    /** The share of a column without a width, %; 0 → the rest of its line */
    public float $auto = 0.0;

    /** @var list<array{box: int, given: bool}> the box of each column of a row with widths in px (Row::fixedBoxes) */
    public array $fixed = [];

    /** One under another on phones (at their mobile width); false keeps the desktop shares */
    public bool $stack = true;

    /** From right to left on the desktop, in the order of the template on phones */
    public bool $reverse = false;

    /** Of the grid, px; by default the content width around it */
    public int|string $width = 0;

    /** A thin line between the columns of a line, on the desktop */
    public bool $divider = false;

    /** The columns of a line of the same height: a table for each line, their box on its cells */
    public bool $equal = false;

    /** The box of each column: a Column can change them */
    public int|string $padding = 0;

    public string $background = '';

    public string $darkBackground = '';

    public string $color = '';

    public string $darkColor = '';

    public bool|string $border = '';

    public string $darkBorder = '';

    public int|string $radius = '';

    public function render(RenderContext $context): string
    {
        $e = $context->e(...);
        $t = $context->theme();

        $width = (int) ($this->width ?: $context->contentWidth());
        $columns = self::UNITS;
        $gap = (int) $t->space($this->gap);
        $rowGap = null === $this->rowGap || '' === $this->rowGap ? $gap : (int) $t->space($this->rowGap);
        $justify = '' === $this->align ? 'left' : $this->align;

        $row = new RowContext(width: $width, stack: $this->stack, reverse: $this->reverse, equal: $this->equal);
        $grid = new GridContext(
            columns: $columns,
            width: $width,
            state: new GridState($columns),
            gap: $gap,
            rowGap: $rowGap,
            valign: $this->valign,
            align: $this->align,
            auto: (int) round($this->auto * $columns / 100),
            stack: $this->stack,
            reverse: $this->reverse,
            divider: $this->divider,
            equal: $this->equal,
            fixed: $this->fixed,
            box: [
                'padding' => $this->padding,
                'background' => $this->background,
                'darkBackground' => $this->darkBackground,
                'color' => $this->color,
                'darkColor' => $this->darkColor,
                'border' => $this->border,
                'darkBorder' => $this->darkBorder,
                'radius' => $this->radius,
                'class' => (string) $context->attributes()->get('class', ''),
                'style' => (string) $context->attributes()->get('style', ''),
            ],
        );

        if (!$this->stack || $this->equal) {
            // The desktop spans on phones too, or the columns of the same height: a table for each line, a cell a
            // column (TableColumns); equal: the gaps are cells, rowGap a table between the lines
            $cells = $context->children([RenderContext::ROW => $row, RenderContext::GRID => $grid]);
            $html = '<div '.Box::outerAttributes($context)->defaults(['class' => 'lp-grid', 'style' => 'text-align: '.$justify.';'.self::margin($justify)]).'>'."\n"
                .TableColumns::lines($cells, $row->state->lines, $width, $justify, $this->reverse, $this->equal ? $rowGap : 0, $this->equal && $this->stack, [] !== $this->fixed)
                .'</div>';
            RowChecker::check($row, 0, $context->warn(...));

            return $html;
        }

        $html = '<div '.Box::outerAttributes($context)->defaults([
            'class' => 'lp-row lp-grid',
            'style' => 'font-size: 0; letter-spacing: 0; text-align: '.$justify.';'.($this->reverse ? ' direction: rtl;' : '').self::margin($justify),
            'dir' => $this->reverse ? 'rtl' : null,
        ]).'>'."\n"
            .'<!--[if mso]><table role="presentation" width="'.$e($width).'" border="0" cellpadding="0" cellspacing="0" align="'.$e('center' === $justify ? 'center' : 'left').'"'.($this->reverse ? ' dir="rtl"' : '').'><tr><![endif]-->'."\n"
            .$context->children([RenderContext::ROW => $row, RenderContext::GRID => $grid])
            .'<!--[if mso]></tr></table><![endif]-->'."\n"
            .'</div>';
        RowChecker::check($row, 0, $context->warn(...));

        return $html;
    }

    /**
     * The margin of the element of a grid narrower than the box around (a width of the CSS of its class): in its place
     * by the alignment.
     */
    private static function margin(string $align): string
    {
        return match ($align) {
            'center' => ' margin: 0 auto;',
            'right' => ' margin-left: auto;',
            default => '',
        };
    }
}
