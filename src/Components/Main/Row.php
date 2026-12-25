<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\Gap;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;
use Typefoundry\Letterpress\Rendering\Sizes;
use Typefoundry\Letterpress\Rendering\State\RowChecker;
use Typefoundry\Letterpress\Rendering\State\RowContext;
use Typefoundry\Letterpress\Rendering\TableColumns;

/**
 * <Row class="cards">
 *     <Column>...</Column>
 *     <Column>...</Column>
 * </Row>.
 *
 * Columns side by side; on phones they go one under another.
 * - reverse: on the desktop the columns go from right to left, on phones one under another in the order of the
 *   template: an image first on phones, on the right on the desktop;
 * - nostack: the columns stay side by side on phones too;
 * - noequal: each column as tall as its content; they stack without @media too;
 * - divider: a thin line between the columns of a line;
 * - columns: how many columns without a width share the row; counted for you.
 * The rest is CSS, of its class:
 * - gap: between the columns; gap: 24px 16px; between the lines, then between the columns;
 * - .cards .Column { width: 33.333%; }: the width of every column; the ones that do not fit start a new line; in
 *
 *   @media (max-width: 600px) the width on phones;
 * - padding, background-color, border, border-radius: the box of each column, a column can change it;
 * - text-align, vertical-align: of the content of the columns.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Row')]
final class Row implements RendersHtml
{
    /** The box of each column, of the class of the row */
    private const BOX = ['padding', 'background', 'darkBackground', 'color', 'darkColor', 'border', 'darkBorder', 'radius'];

    /** gap of the CSS of its class: gap: 16px; or gap: 8px 24px; between the lines then between the columns */
    public int|string $gap = '';

    /** A thin line between the columns of a line */
    public bool $divider = false;

    /** The box of each column, of its class: a Column can change it */
    public int|string $padding = 0;

    public string $background = '';

    public string $darkBackground = '';

    public string $color = '';

    public string $darkColor = '';

    public bool|string $border = '';

    public string $darkBorder = '';

    public int|string $radius = '';

    /** How many columns: counted by the template engine; 0 → counted when the row is rendered */
    public int|string $columns = 0;

    /** @var list<string> the width of each column, of the CSS of its class; '' without one: set for you */
    public array $widths = [];

    /** @var list<string> the margin-left of each column, of the CSS of its class: set for you */
    public array $offsets = [];

    /** @var list<string> the width on phones of each column, of the CSS of its class: set for you */
    public array $mobileWidths = [];

    public bool $reverse = false;

    public bool $stack = true;

    /** The columns of the same height: a table, their box on its cells; false: each of the height of its content */
    public bool $equal = true;

    /** width of the CSS of its class, px: width: 440px; the content width by default */
    public int|string $width = 0;

    /** text-align of the CSS of its class: the columns narrower than the row */
    public string $align = 'left';

    /** Of the content of the columns: top | middle | bottom; a column's own valign wins */
    public string $valign = '';

    public function render(RenderContext $context): string
    {
        $e = $context->e(...);
        $a = $context->attributes();
        $t = $context->theme();

        $width = (int) ($this->width ?: ($context->inherited(RenderContext::CONTENT_WIDTH) ?? $t->containerWidth));
        $columns = (int) $this->columns;
        if ($columns < 1) {
            // Not counted in the template: the columns are made by a loop, under a condition, or their class is an
            // expression. Rendered once to count them and read their widths
            $probe = new RowContext($width, stack: $this->stack, equal: $this->equal);
            $context->probeChildren([RenderContext::ROW => $probe, RenderContext::GRID => null]);
            $columns = max(1, $probe->state->count);
            $sizes = $probe->state->sizes;
        } else {
            $sizes = [];
            for ($i = 0; $i < $columns; ++$i) {
                $sizes[] = [(string) ($this->widths[$i] ?? ''), (string) ($this->offsets[$i] ?? ''), (string) ($this->mobileWidths[$i] ?? '')];
            }
        }
        // The cells of a table do not wrap: with a width of its own on phones the columns are inline-block
        if ($this->stack && $this->equal && Sizes::mobileWidths($sizes)) {
            $this->equal = false;
        }
        $layout = Sizes::rowLayout($sizes, $width);
        if ($layout['wraps'] || $layout['offset'] || $this->divider || Gap::given($this->gap) || $this->hasBox()) {
            $fixed = $layout['wraps'] || $layout['offset'] ? [] : $this->fixedBoxes($sizes, $width, (int) $context->theme()->space(Gap::of($this->gap)[1] ?: 0));

            return $this->renderGrid($context, $width, $layout['auto'], $fixed);
        }

        $widths = array_map(static fn (array $size): string => $size[0], $sizes);
        $row = new RowContext(
            width: $width,
            columns: $columns,
            autoWidth: Sizes::autoColumnWidth($widths, $width),
            stack: $this->stack,
            reverse: $this->reverse,
            equal: $this->equal,
            valign: $this->valign,
            fixedColumns: [] !== array_filter($widths, static fn (string $width): bool => '' !== trim($width) && !str_ends_with(trim($width), '%')),
        );

        if (!$this->stack || $this->equal) {
            // Side by side on phones too: a table, a cell a column (TableColumns)
            $cells = $context->children([RenderContext::ROW => $row, RenderContext::GRID => null]);
            $narrow = $this->isNarrow($context, $width);
            $html = TableColumns::open($this->reverse, (string) $a->defaults([
                'class' => 'lp-row '.TableColumns::CLASS_NAME,
                // Its width is of the box around it: the one of its class would be wider than a phone
                'style' => $narrow ? 'width: 100%;' : null,
                'dir' => $this->reverse ? 'rtl' : null,
            ]))
                .TableColumns::fill($cells, $row->state->total, $width, $this->align, $this->reverse, $this->equal && $this->stack, !$this->stack && $row->fixedColumns)
                .TableColumns::close();
            RowChecker::check($row, $row->columns, $context->warn(...));

            return $narrow ? TableColumns::narrow($html, $width, $this->align) : $html;
        }

        // font-size and letter-spacing 0: the space between the inline-block columns, and the letter-spacing a
        // browser puts after each of them, would push the last one under the others
        $html = '<div '.$a->defaults([
            'class' => 'lp-row',
            // A width of the CSS of its class is on this element too: it is where the columns are
            'style' => 'font-size: 0; letter-spacing: 0; text-align: '.$this->align.';'.($this->reverse ? ' direction: rtl;' : '').self::margin($this->align),
            'dir' => $this->reverse ? 'rtl' : null,
        ]).'>'."\n"
            .'<!--[if mso]><table role="presentation" width="'.$e($width).'" border="0" cellpadding="0" cellspacing="0" align="'.$e('center' == $this->align ? 'center' : 'left').'"'.($this->reverse ? ' dir="rtl"' : '').'><tr><![endif]-->'."\n"
            .$context->children([RenderContext::ROW => $row, RenderContext::GRID => null])
            .'<!--[if mso]></tr></table><![endif]-->'."\n"
            .'</div>';
        RowChecker::check($row, $row->columns, $context->warn(...));

        return $html;
    }

    /**
     * The columns that wrap, have room on their left, gaps, a divider or a box of the row: a grid (Grid), each
     * column its share of the line.
     *
     * @param float                              $auto  the share of a column without a width, %; 0 → the rest of its line
     * @param list<array{box: int, given: bool}> $fixed the boxes of the columns of a row in px (fixedBoxes)
     */
    private function renderGrid(RenderContext $context, int $width, float $auto, array $fixed): string
    {
        $grid = new Grid();
        [$rowGap, $gap] = Gap::of($this->gap);
        $grid->gap = '' === $gap ? 0 : $gap;
        $grid->rowGap = '' === $rowGap ? null : $rowGap;
        $grid->valign = '' === $this->valign ? 'top' : $this->valign;
        $grid->align = 'left' === $this->align ? '' : $this->align;
        $grid->auto = $auto;
        $grid->fixed = $fixed;
        $grid->stack = $this->stack;
        $grid->reverse = $this->reverse;
        $grid->width = $width;
        $grid->divider = $this->divider;
        $grid->equal = $this->equal;
        foreach (self::BOX as $name) {
            $grid->{$name} = $this->{$name};
        }

        $html = $grid->render($context);

        return (!$this->stack || $this->equal) && $this->isNarrow($context, $width) ? TableColumns::narrow($html, $width, $this->align) : $html;
    }

    /**
     * The columns that stay side by side on phones, some with a width in px: it stays px there, with a gap or a box of
     * the row too. The gap is outside of it, the columns without a width share what is left.
     *
     * @param list<array{0: string, 1: string, 2?: string}> $sizes
     *
     * @return list<array{box: int, given: bool}> the box of each column, px; [] → the columns are shares of the row
     */
    private function fixedBoxes(array $sizes, int $width, int $gap): array
    {
        if ($this->stack) {
            return [];
        }
        $left = $width - $gap * (\count($sizes) - 1);
        $free = 0;
        foreach ($sizes as [$given]) {
            if ('' === $given) {
                ++$free;
            } elseif (1 === preg_match('/^\d+(?:\.\d+)?(?:px)?$/i', $given)) {
                $left -= (int) $given;
            } else {
                return [];
            }
        }
        if ($free === \count($sizes) || $left < $free) {
            return [];
        }
        $boxes = [];
        foreach ($sizes as [$given]) {
            // What the division leaves goes to the last ones: the boxes and the gaps are the width of the row
            $box = '' === $given ? intdiv($left, $free) : (int) $given;
            if ('' === $given) {
                $left -= $box;
                --$free;
            }
            $boxes[] = ['box' => $box, 'given' => '' !== $given];
        }

        return $boxes;
    }

    /**
     * Its class gives it a width less than the one of the box around: a table in % would be as wide as that box.
     */
    private function isNarrow(RenderContext $context, int $width): bool
    {
        return (int) $this->width > 0 && $width < (int) ($context->inherited(RenderContext::CONTENT_WIDTH) ?? $context->theme()->containerWidth);
    }

    /**
     * Its class gives the columns a box: padding, background, border, radius (a color of the text alone is not one).
     */
    private function hasBox(): bool
    {
        foreach (['padding', 'background', 'border', 'radius'] as $name) {
            $value = $this->{$name};
            if ('' !== $value && false !== $value && 0 !== $value && '0' !== $value) {
                return true;
            }
        }

        return false;
    }

    /**
     * The margin of the element of a row narrower than the box around: in its place by the alignment.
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
