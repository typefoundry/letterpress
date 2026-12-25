<?php

namespace Typefoundry\Letterpress\Rendering;

/**
 * The columns that stay side by side on phones too (<Row nostack>), and the columns of the same height, one under another on phones: a table, a cell
 * a column, its width in % of the row. As the columns of Foundation for E-mails: the same in every mail client,
 * Outlook included, without inline-block and without a table of its own for Outlook; the columns of a line are of
 * the same height.
 *
 * The columns narrower than the row together leave an empty cell for the rest, before or after them by align.
 *
 * @internal
 */
final class TableColumns
{
    /** Between the lines of a <Grid :stack="false">, put by its columns */
    public const LINE = '<!--lp-grid-line-->';

    /**
     * <table …><tr>; $attributes: of the tag of the row (class, id…) with style() and dir="rtl" when reversed,
     * null for those alone (the next line of a grid).
     */
    public static function open(bool $reverse, ?string $attributes = null): string
    {
        $attributes ??= 'class="'.self::CLASS_NAME.'"'.($reverse ? ' dir="rtl"' : '');

        // width="100%", not the px of the row: the table follows the box around on phones whatever its class
        return '<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" '.$attributes.'><tr>'."\n";
    }

    public static function close(): string
    {
        return '</tr></table>'."\n";
    }

    /**
     * The class of the table: 100% of the box around, the widths of its cells kept whatever their content
     * (components.css); not inline, so that a class of the row changes the width.
     */
    public const CLASS_NAME = 'lp-row-table';

    /**
     * The cells of the columns with an empty cell for what they leave of the row: after them for align="left",
     * before for "right", on both sides for "center"; in a reversed row the other way round, as it goes from right
     * to left.
     *
     * @param bool $fixed the columns are in px on phones too (nostack): the empty cells take what is left there, a % of
     *                    the desktop would push the columns out of the screen
     */
    public static function fill(string $cells, int $used, int $width, string $align, bool $reverse, bool $hideOnPhones = false, bool $fixed = false): string
    {
        // Content without a column (<Row><Text>…</Text></Row>): one cell of the whole row, not text in <tr>
        if ($used <= 0 && '' !== trim($cells)) {
            return '<td style="width: 100%;">'."\n".$cells.'</td>'."\n";
        }
        $rest = $width - $used;
        // Up to 1% is what the columns lose rounded down to a px (thirds of 536): not an empty cell
        if ($rest <= intdiv($width, 100) || $width <= 0) {
            return $cells;
        }
        if ('center' === $align) {
            $before = intdiv($rest, 2);

            return self::spacer($before, $width, $hideOnPhones, fixed: $fixed).$cells.self::spacer($rest - $before, $width, $hideOnPhones, fixed: $fixed);
        }

        return ('right' === $align) !== $reverse
            ? self::spacer($rest, $width, $hideOnPhones, fixed: $fixed).$cells
            : $cells.self::spacer($rest, $width, $hideOnPhones, fixed: $fixed);
    }

    /**
     * A row narrower than the box around it: up to $width, on phones as wide as the screen, in its place by the
     * alignment; Outlook, without max-width, gets a table of that width.
     */
    public static function narrow(string $html, int $width, string $align): string
    {
        $margin = match ($align) {
            'center' => ' margin: 0 auto;',
            'right' => ' margin-left: auto;',
            default => '',
        };

        return '<!--[if mso]><table role="presentation" width="'.$width.'" border="0" cellpadding="0" cellspacing="0" align="'.(\in_array($align, ['center', 'right'], true) ? $align : 'left').'"><tr><td><![endif]-->'."\n"
            .'<div style="max-width: '.$width.'px;'.$margin.'">'.$html.'</div>'."\n"
            .'<!--[if mso]></td></tr></table><![endif]-->'."\n";
    }

    /**
     * The width of a column in % of the row: 4 decimals at most.
     */
    public static function percent(int $columnWidth, int $rowWidth): string
    {
        return $rowWidth > 0 ? round($columnWidth / $rowWidth * 100, 4).'%' : '100%';
    }

    /**
     * The lines of a grid, LINE between them: a table each, with the rest of the line around its columns.
     *
     * @param list<int> $used    the width of the columns of each line
     * @param int       $lineGap between the lines, px: a table of that height (equal, its rowGap)
     * @param bool      $fixed   the columns are in px on phones too, as in fill()
     */
    public static function lines(string $cells, array $used, int $width, string $align, bool $reverse, int $lineGap = 0, bool $hideOnPhones = false, bool $fixed = false): string
    {
        $html = '';
        foreach (explode(self::LINE, $cells) as $i => $line) {
            if ($i > 0 && $lineGap > 0) {
                $html .= '<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0"><tr><td height="'.$lineGap.'" style="height: '.$lineGap.'px; line-height: '.$lineGap.'px; font-size: 1px; mso-line-height-rule: exactly;">&nbsp;</td></tr></table>'."\n";
            }
            $html .= self::open($reverse)
                .self::fill($line, $used[$i] ?? $width, $width, $align, $reverse, $hideOnPhones, $fixed)
                .self::close();
        }

        return $html;
    }

    /**
     * An empty cell of $px: the rest of a line, a gap between the columns of a grid.
     *
     * @param bool   $hideOnPhones the cells stack on phones: no room to keep there
     * @param string $style        more of its style: the line of a divider
     * @param bool   $fixed        without a width: what the columns in px leave
     * @param string $class        of the cell: the dark color of the line of a divider
     * @param bool   $inPx         the gap of a row in px: the same on phones, not a share
     */
    public static function spacer(int $px, int $width, bool $hideOnPhones = false, string $style = '', bool $fixed = false, string $class = '', bool $inPx = false): string
    {
        $class = trim(($hideOnPhones ? self::GAP_CLASS : '').' '.$class);

        return $px > 0
            ? '<td'.($fixed ? '' : ' width="'.$px.'"').('' !== $class ? ' class="'.$class.'"' : '').' style="'.($fixed ? '' : 'width: '.($inPx ? $px.'px' : self::percent($px, $width)).'; ').'font-size: 0; line-height: 0;'.('' !== $style ? ' '.$style : '').'">&nbsp;</td>'."\n"
            : '';
    }

    /** The cell of a column of a row that stacks: the box on the cell of the line, 100% on phones */
    public const EQUAL_CLASS = 'lp-eq-cell';

    /** An empty cell of such a row: hidden on phones, where the cells go one under another */
    public const GAP_CLASS = 'lp-eq-gap';
}
