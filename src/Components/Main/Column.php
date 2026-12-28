<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Component\ComponentAttributes;
use Typefoundry\Letterpress\Css\CssClass;
use Typefoundry\Letterpress\Rendering\Box;
use Typefoundry\Letterpress\Rendering\BoxComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\SizedComponent;
use Typefoundry\Letterpress\Rendering\Sizes;
use Typefoundry\Letterpress\Rendering\State\GridContext;
use Typefoundry\Letterpress\Rendering\State\RowContext;
use Typefoundry\Letterpress\Rendering\TableColumns;

/**
 * <Column class="photo">: a column of <Row>. Its look and its width are CSS, of its class.
 *
 * - width: 50%; (w-1/2), width: 200px; (w-[200px]); without one the columns share what the others leave, equally. The
 *   columns that are over 100% together go to the next line;
 * - width in @media (mobile:w-1/2): the one on phones, 100% by default, one under another;
 * - margin-left (ml-[8.333%]): room on its left in its row, on the desktop;
 * - padding, gap, background-color, color, border, border-radius, text-align, vertical-align: its box; in a row with a
 *   box of its class, the box of the row unless the column changes it.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Column')]
final class Column implements BoxComponent, SizedComponent
{
    /** In <Row>: "50%", "200px", "200"; '' → a share of what the other columns leave */
    public int|string $width = '';

    /** In <Row>, on phones: "100%", "40%", "1/3", "160px", "full", "auto" */
    public int|string $mobileWidth = '';

    /** In <Row>: room on its left, margin-left of its class: "8.333%", "40"; on the desktop */
    public int|string $marginLeft = '';

    /** Between the components right inside it: gap of the CSS of its class, gap: 16px; */
    public int|string $gap = '';

    /** The gap on phones */
    public int|string $mobileGap = '';

    public int|string $padding = 0;

    public int|string $mobilePadding = '';

    public string $background = '';

    public string $darkBackground = '';

    public string $color = '';

    public string $darkColor = '';

    public bool|string $border = '';

    public string $darkBorder = '';

    public int|string $radius = '';

    public string $align = '';

    public string $mobileAlign = '';

    /** Of its content: top | middle | bottom; '' → top in <Row>, the one of the grid in a grid <Row> */
    public string $valign = '';

    /** In a grid of the same height (equal): the gaps on its left and right, px, empty cells around its box; set by the grid */
    private int $gapLeft = 0;

    private int $gapRight = 0;

    /** In a grid of the same height (equal): the space above it on phones, where the columns of a line go one under another */
    private int $mobileTop = 0;

    /** In such a grid with a divider: the line in its left gap */
    private bool $dividerLeft = false;

    /** With a divider: the gaps drawn, a half of the gutter on both sides of the line; null → gapLeft, gapRight */
    private ?int $drawLeft = null;

    private ?int $drawRight = null;

    /** A column of the grid of a <Row>: its width is its share of the line, in px */
    private bool $inGrid = false;

    /** Its box is a cell inside of it (renderInGrid()): this one is its place alone, the gutters */
    private bool $boxInside = false;

    /** In a grid of columns in px (Row::fixedBoxes): true: its own width in px, false: what the others leave */
    private ?bool $fixed = null;

    /** The box a column in a grid <Row> takes from the grid unless given */
    private const GRID_BOX = ['padding', 'background', 'darkBackground', 'color', 'darkColor', 'border', 'darkBorder', 'radius'];

    public static function sizeProps(): array
    {
        return ['width', 'mobileWidth', 'marginLeft'];
    }

    public function render(RenderContext $context): string
    {
        if ($context->inherited(RenderContext::GRID) instanceof GridContext) {
            return $this->renderInGrid($context);
        }

        $e = $context->e(...);
        $a = $context->attributes();
        $t = $context->theme();

        $row = $context->inherited(RenderContext::ROW);
        if (!$row instanceof RowContext) {
            $context->warn('<Column> is not inside <Row>: the columns are not side by side in Outlook', 'Put the columns into <Row>.');
            $row = new RowContext((int) ($context->inherited(RenderContext::CONTENT_WIDTH) ?? $t->containerWidth));
        }
        // Its width and room on the left of the CSS: the row reads them when it counts its columns (a probe)
        $row->state->sizes[] = [trim((string) $this->width), trim((string) $this->marginLeft), trim((string) $this->mobileWidth)];
        $valign = $this->valign ?: $row->valign ?: 'top';
        // Without width: the rest of the row after the columns with one, or an equal share
        $autoWidth = $row->autoWidth;
        if ('' === $this->width && null === $autoWidth) {
            // The widths were not known when the template was read (width="{{ share }}%"): the columns before this
            // one have taken theirs, this one shares the rest with the columns after it
            $left = $row->columns - $row->state->count;
            if ($row->state->sized && $left > 0 && $row->state->total < $row->width) {
                $autoWidth = intdiv($row->width - $row->state->total, $left);
            }
        }
        $columnWidth = '' === $this->width && $autoWidth ? $autoWidth : Sizes::columnWidth($this->width, $row->width, $row->columns);
        $row->state->add($columnWidth);
        $row->state->sized = $row->state->sized || '' !== trim((string) $this->width);
        $contentWidth = $columnWidth - $context->paddingX($this->padding) - Box::borderX($t, $this->border);
        $mobileWidth = $this->mobileWidth ?: '100%';
        $mobileClass = $row->stack ? Sizes::mobileWidthClass($mobileWidth, $columnWidth, $row->width) : '';
        $wrongWidth = $row->stack && '' === $mobileClass;
        if ($wrongWidth) {
            $context->warn('mobile:width="'.$mobileWidth.'" of <Column> is not a width: the column is 100% on phones', 'Give "40%", "1/3", "160px", "full" or "auto".');
            $mobileClass = 'lp-mw-100p';
        }
        $reverse = $row->reverse;

        // The box of the cell: valign top by default
        $box = $this;
        if ($valign !== $this->valign) {
            $box = clone $this;
            $box->valign = $valign;
        }

        if ($row->equal) {
            // The template did not tell the row (a default of the theme): the cells of its table do not wrap
            if ($row->stack && !$wrongWidth && Sizes::mobileWidths([['', '', (string) $this->mobileWidth]])) {
                $context->warn('mobile:width="'.$this->mobileWidth.'" of <Column> is not used: the column is 100% on phones', 'Give it with the class of the column, or write <Row noequal>.');
            }

            return $this->renderEqual($context, $box, $row, $columnWidth, $valign);
        }

        if (!$row->stack) {
            if ('' !== $this->mobileWidth) {
                $context->warn('mobile:width of a <Column> of <Row :stack="false"> is not used: the row keeps its widths on phones', 'A width in px stays px on phones and a column without width takes the rest; for other widths on phones, let the row stack.');
            }
            $widthStyle = $this->fixedWidth($row, $columnWidth);

            // A cell of the table of the row (TableColumns), for the layout alone: the box, its class and style on
            // the cell inside, as in a column that stacks (a class display: block of the template does not undo the
            // row). padding: 0 inline: ".total td { padding-top }" of a stylesheet is for the cell inside only
            return '<td'.('' !== $widthStyle ? ' width="'.$e($columnWidth).'"' : '').' valign="'.$e($valign).'" '.Box::outerAttributes($context)->defaults([
                'class' => 'lp-column',
                'style' => ltrim($widthStyle.' padding: 0; vertical-align: '.$valign.';'.($reverse ? ' direction: ltr;' : '')),
                'dir' => $reverse ? 'ltr' : null,
            ]).'>'."\n"
                .'    <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0">'."\n"
                .'        <tr>'."\n"
                .'            <td'.Box::cell($context, $box, $this->boxInside ? [] : ['lp-column-cell']).'>'."\n"
                .'                '.Box::children($context, $box, [RenderContext::CONTENT_WIDTH => $contentWidth, RenderContext::ROW => null]).'            </td>'."\n"
                .'        </tr>'."\n"
                .'    </table>'."\n"
                .'</td>'."\n";
        }

        $widthStyle = 'width: 100%; max-width: '.$columnWidth.'px;';

        return '<!--[if mso]><td width="'.$e($columnWidth).'" valign="'.$e($valign).'" style="width: '.$e($columnWidth).'px;"'.($reverse ? ' dir="ltr"' : '').'><![endif]-->'."\n"
            .'<div '.Box::outerAttributes($context)->defaults([
                'class' => trim('lp-column '.$mobileClass),
                'style' => 'display: inline-block; vertical-align: '.$valign.'; '.$widthStyle.' font-size: '.$t->fontSize.'px; letter-spacing: normal;'.($reverse ? ' direction: ltr;' : ''),
                'dir' => $reverse ? 'ltr' : null,
            ]).'>'."\n"
            .'    <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0">'."\n"
            .'        <tr>'."\n"
            .'            <td'.Box::cell($context, $box, $this->boxInside ? [] : ['lp-column-cell']).'>'."\n"
            .'                '.Box::children($context, $box, [RenderContext::CONTENT_WIDTH => $contentWidth, RenderContext::ROW => null]).'            </td>'."\n"
            .'        </tr>'."\n"
            .'    </table>'."\n"
            .'</div>'."\n"
            .'<!--[if mso]></td><![endif]-->'."\n";
    }

    /**
     * The width of a cell of a row that does not stack, on phones as on the desktop: a width in px stays px (an avatar,
     * a button), a width in % stays a share, a column without width takes what the others leave in a row with px
     * columns ('': no width). The columns of a grid are shares of the line.
     */
    private function fixedWidth(RowContext $row, int $columnWidth): string
    {
        $given = trim((string) $this->width);

        return match (true) {
            true === $this->fixed => 'width: '.$columnWidth.'px;',
            false === $this->fixed => '',
            $this->inGrid, str_ends_with($given, '%') => 'width: '.TableColumns::percent($columnWidth, $row->width).';',
            '' !== $given => 'width: '.$columnWidth.'px;',
            $row->fixedColumns => '',
            default => 'width: '.TableColumns::percent($columnWidth, $row->width).';',
        };
    }

    /**
     * A column of the height of its line, in a plain row and in a grid: its box on the cell of the table of the line, so
     * that the cells of a line, of the same height, are its height; the gaps of a grid are empty cells around it. On phones the cell
     * is 100% (TableColumns::EQUAL_CLASS), the gaps hidden.
     */
    private function renderEqual(RenderContext $context, self $box, RowContext $row, int $columnWidth, string $valign): string
    {
        $e = $context->e(...);
        $t = $context->theme();
        $stack = $row->stack;
        // In the order of the template: the gap toward the column before, the box, the gap toward the next; a
        // reversed line (dir="rtl") puts them from right to left, the gaps too
        [$left, $right] = [$this->gapLeft, $this->gapRight];
        $boxWidth = max(0, $columnWidth - $this->gapLeft - $this->gapRight);
        $contentWidth = $boxWidth - $context->paddingX($box->padding) - Box::borderX($t, $box->border);
        $left = $this->drawLeft ?? $left;
        $right = $this->drawRight ?? $right;
        // The divider in the middle of the gutter: on the edge of the gap toward the column before
        $divider = $this->dividerLeft ? 'border-'.($row->reverse ? 'right' : 'left').': 1px solid '.$t->color('border').';' : '';
        $classes = ['lp-column', 'lp-column-cell', $stack ? TableColumns::EQUAL_CLASS : '', $stack && $this->mobileTop > 0 ? CssClass::of('emt', (string) $this->mobileTop) : ''];
        // Without a gap: on the edge of the cell itself, unless its box has a border there
        $edge = '' !== $divider && $left < 1 && 0 === Box::borderX($t, $box->border) ? ' '.$divider : '';
        if ('' !== $edge) {
            array_push($classes, $stack ? 'lp-grid-divider' : '', $t->colorClass('border', 'border'));
        }
        $width = 'width: '.TableColumns::percent($boxWidth, $row->width).';';
        if (!$stack) {
            $width = $this->fixedWidth($row, $boxWidth);
        }
        // The width is of the box with its padding, in % too: without it the padding of a column narrows the others
        $width .= '' !== $width && $contentWidth < $boxWidth ? ' box-sizing: border-box;' : '';

        return TableColumns::spacer($left, $row->width, $stack, $divider, class: '' !== $divider ? $t->colorClass('border', 'border') : '', inPx: null !== $this->fixed)
            .'<td'.('' !== $width ? ' width="'.$e($boxWidth).'"' : '').($row->reverse ? ' dir="ltr"' : '')
            .Box::cell($context, $box, $classes, ltrim($width.$edge.($row->reverse ? ' direction: ltr;' : ''))).'>'."\n"
            .'    '.Box::children($context, $box, [RenderContext::CONTENT_WIDTH => $contentWidth, RenderContext::ROW => null]).'</td>'."\n"
            .TableColumns::spacer($right, $row->width, $stack, inPx: null !== $this->fixed);
    }

    /**
     * A column of a grid <Row>: a column of the row of the grid, its width from the span, inside a Section when it has a
     * box of its own or of the grid.
     */
    private function renderInGrid(RenderContext $context): string
    {
        $t = $context->theme();

        $grid = $context->inherited(RenderContext::GRID);
        \assert($grid instanceof GridContext);
        $row = $context->inherited(RenderContext::ROW);
        if (!$row instanceof RowContext) {
            $row = new RowContext($grid->width, stack: $grid->stack, reverse: $grid->reverse);
        }
        $state = $grid->state;

        $c = $grid->columns;
        $g = $grid->gap;
        $w = $grid->width;
        // Its width and room on the left, shares of the line in the units of the grid; without a width the share of
        // what the others leave; on phones 100% unless given, "auto" the share it has on the desktop
        $units = static fn (mixed $width): ?int => null === ($share = Sizes::share($width, $grid->width)) ? null : (int) round(min(100, $share) * $grid->columns / 100);
        $span = $units($this->width) ?? $grid->auto;
        $mobileSpan = 'auto' === strtolower(trim((string) $this->mobileWidth)) ? $span : $units($this->mobileWidth);
        if ('' !== trim((string) $this->mobileWidth) && null === $mobileSpan) {
            $context->warn('mobile:width="'.$this->mobileWidth.'" of <Column> is not a width: the column is 100% on phones', 'Give "40%", "1/3", "160px", "full" or "auto".');
        }
        $place = $state->place($span, $units($this->marginLeft) ?? 0, $mobileSpan ?: $grid->columns);
        $s = $place['start'] + $place['offset'];
        $left = (int) round($place['offset'] * $w / $c + $g * $s / $c);
        $right = (int) round($g * (1 - ($s + $place['span']) / $c));
        $top = $place['line'] > 0 ? $grid->rowGap : 0;
        $ms = $place['mobileStart'];
        $mobileLeft = (int) round($g * $ms / $c);
        $mobileRight = (int) round($g * (1 - ($ms + $place['mobileSpan']) / $c));
        $mobileTop = $place['mobileLine'] > 0 ? $grid->rowGap : 0;
        // The edges of the column rounded down: the widths of a line add up to the grid exactly
        $columnWidth = (int) (floor(($s + $place['span']) * $w / $c) - floor($place['start'] * $w / $c));
        // A row in px: the box is the width of the column, the gap outside of it, a half on each side
        $index = $row->state->count;
        $fixed = $grid->fixed[$index] ?? null;
        if (null !== $fixed) {
            $left = $index > 0 ? $g - intdiv($g, 2) : 0;
            $right = $index < \count($grid->fixed) - 1 ? intdiv($g, 2) : 0;
            $columnWidth = $fixed['box'] + $left + $right;
        }
        // reverse: the columns go from right to left on the desktop, so do their gutters
        if ($grid->reverse) {
            [$left, $right] = [$right, $left];
        }

        // The box around the content: the props of the column, or the ones of the grid
        $section = new Section();
        $box = false;
        foreach (self::GRID_BOX as $name) {
            $value = self::given($this->{$name}) ? $this->{$name} : ($grid->box[$name] ?? null);
            if (self::given($value)) {
                $section->{$name} = 'border' === $name && true !== $value ? (string) $value : $value;
                $box = true;
            }
        }
        if ('' !== $this->mobilePadding) {
            $section->mobilePadding = $this->mobilePadding;
            $box = true;
        }
        // The gap between the components inside it: on the box of the content, whichever it is
        $section->gap = $this->gap;
        $section->mobileGap = $this->mobileGap;
        $a = $context->attributes();
        // The CSS that is not a prop (border-top, box-shadow) comes from both classes, as on one tag of a web page
        $class = RenderContext::classes([(string) ($grid->box['class'] ?? ''), (string) ($a->get('class') ?? '')]);
        $style = trim(((string) ($grid->box['style'] ?? '')).' '.((string) ($a->get('style') ?? '')));
        $box = $box || '' !== $class || '' !== $style;

        $html = '';
        if ($place['newLine']) {
            $row->state->newLine();
        }
        if ($place['newLine'] && (!$grid->stack || $grid->equal)) {
            // A table of its own for each line: Grid puts the rest of each line around its columns
            $html .= TableColumns::LINE;
        } elseif ($place['newLine']) {
            $html .= '<!--[if mso]></tr></table><table role="presentation" width="'.$w.'" border="0" cellpadding="0" cellspacing="0" align="left"'.($grid->reverse ? ' dir="rtl"' : '').'><tr><![endif]-->'."\n";
        }

        if ($grid->equal) {
            // The box on the cell of the line, the gutters empty cells around it, rowGap a table between the lines
            $column = new self();
            $column->width = $columnWidth;
            $column->inGrid = true;
            $column->fixed = $fixed['given'] ?? null;
            $column->valign = $this->valign ?: $grid->valign;
            $column->align = $this->align ?: $grid->align;
            $column->mobileAlign = $this->mobileAlign;
            foreach ([...self::GRID_BOX, 'mobilePadding'] as $name) {
                if (self::given($section->{$name} ?? null)) {
                    $column->{$name} = $section->{$name};
                }
            }
            // The gaps toward the column before and after: $left and $right are swapped above for reverse
            $column->gapLeft = $grid->reverse ? $right : $left;
            $column->gapRight = $grid->reverse ? $left : $right;
            $column->mobileTop = $place['start'] > 0 ? $grid->rowGap : 0;
            $column->dividerLeft = $grid->divider && $place['start'] > 0;
            if ($grid->divider && 0 === $place['offset'] && null === $fixed) {
                // The shares of the gutter are not halves with three columns and more: the line would not be in its middle
                $column->drawLeft = $place['start'] > 0 ? $g - intdiv($g, 2) : 0;
                // Up to 1% is the rounding of thirds, not a column after it
                $column->drawRight = $c - $place['start'] - $place['span'] > intdiv($c, 100) ? intdiv($g, 2) : 0;
            }
            $column->gap = $this->gap;
            $column->mobileGap = $this->mobileGap;

            return $html.$column->render($context->with(
                static fn (array $changes): string => $context->children([...$changes, RenderContext::GRID => null]),
                new ComponentAttributes(array_filter(['class' => $class, 'style' => $style])),
                [RenderContext::ROW => $row, RenderContext::GRID => null],
            ));
        }

        $column = new self();
        $column->width = $columnWidth;
        $column->inGrid = true;
        $column->fixed = $fixed['given'] ?? null;
        $column->mobileWidth = $grid->stack ? round($place['mobileSpan'] / $c * 100, 4).'%' : '';
        $column->valign = $this->valign ?: $grid->valign;
        $column->align = $this->align ?: $grid->align;
        $column->mobileAlign = $this->mobileAlign;
        $column->gap = $this->gap;
        $column->mobileGap = $this->mobileGap;
        $column->padding = $top.' '.$right.' 0 '.$left;
        $column->mobilePadding = $grid->stack ? $mobileTop.' '.$mobileRight.' 0 '.$mobileLeft : '';
        // The divider: between the columns of a line, not before the first one (its offset is room, not a column);
        // on phones the columns go one under another, without it
        $columnAttributes = new ComponentAttributes($grid->divider && $place['start'] > 0 ? array_filter([
            'class' => RenderContext::classes([$grid->stack ? 'lp-grid-divider' : '', $t->colorClass('border', 'border')]),
            'style' => 'border-'.($grid->reverse ? 'right' : 'left').': 1px solid '.$t->color('border').';',
        ]) : []);

        // The content of the column: inside a Section when it has a box; a Grid inside is a grid of its own
        $content = static fn (array $changes): string => $context->children([...$changes, RenderContext::GRID => null]);
        if ($box) {
            $sectionAttributes = new ComponentAttributes(array_filter(['class' => $class, 'style' => $style]));
            // The cell of the column is the one of its box: .Column of the CSS is its look, .Section is not
            $column->boxInside = true;
            $content = static fn (array $changes): string => (string) preg_replace('/\blp-section-cell\b/', 'lp-column-cell', $section->render($context->with(
                static fn (array $inner): string => $context->children([...$changes, ...$inner, RenderContext::GRID => null]),
                $sectionAttributes,
                [RenderContext::CONTENT_WIDTH => $changes[RenderContext::CONTENT_WIDTH] ?? $columnWidth, RenderContext::ROW => null, RenderContext::GRID => null],
            )), 1);
        }

        // The column of the row, out of the grid: it is not a column of the grid again
        return $html.$column->render($context->with($content, $columnAttributes, [RenderContext::ROW => $row, RenderContext::GRID => null]));
    }

    /**
     * A prop given: not null, '', false or 0.
     */
    private static function given(mixed $value): bool
    {
        return null !== $value && '' !== $value && false !== $value && 0 !== $value;
    }
}
