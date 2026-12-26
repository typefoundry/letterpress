<?php

namespace Typefoundry\Letterpress\Css;

use Typefoundry\Letterpress\Rendering\TableColumns;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Theme\Themes;

/**
 * The rules for phones of the classes the layout components put into the HTML, only of those it has:
 * - lp-mw-40p, lp-mw-120px: the width of a column (mobile:w-1/2 of a <Column>, width in @media);
 * - lp-mp-16-24: the padding (mobilePadding of <Container>, <Section>, <Column>, <Background>);
 * - lp-mh-24: the height on phones of a gap or an empty <Section height>, its cell and its line height too;
 * - lp-mbh-240: the height on phones of the cell of a <Background>, its content untouched;
 * - lp-ma-center: the alignment of the text on phones (mobile:align);
 * - lp-eq-cell, lp-eq-gap, lp-emt-16: the cells of a <Row> one under another, the gaps hidden,
 *   the space above a cell;
 * - lp-table-cards: the rows of <Table cards> as cards, a cell a line with the name of its column;
 * - lp-dbg-000000, lp-dc-ffffff, lp-dbc-333333: the background, text and border colors of dark:background,
 *   dark:color, dark:border, in the dark mode of the mail client (prefers-color-scheme, and [data-ogsb] /
 *   [data-ogsc] of Outlook.com).
 *
 * @media cannot be inlined: the rules stay in <style> with !important, the inlined styles would win otherwise.
 * Mail clients without @media (the Gmail app with an account that is not of Google, some old Android ones)
 * keep the desktop sizes: the columns go one under another by themselves, at full width.
 */
final class ResponsiveCssProvider implements CssProviderInterface, HeadCssInterface
{
    private readonly Themes $themes;

    private const WIDTH_PATTERN = '/(?<![\w-])'.CssClass::PREFIX.'mw-(\d+(?:_\d+)?)(px|p)(?![\w-])/';

    private const PADDING_PATTERN = '/(?<![\w-])'.CssClass::PREFIX.'mp-(\d+(?:-\d+){0,3})(?![\w-])/';

    private const HEIGHT_PATTERN = '/(?<![\w-])'.CssClass::PREFIX.'mh-(\d+)(?![\w-])/';

    private const BOX_HEIGHT_PATTERN = '/(?<![\w-])'.CssClass::PREFIX.'mbh-(\d+)(?![\w-])/';

    private const ALIGN_PATTERN = '/(?<![\w-])'.CssClass::PREFIX.'ma-(left|center|right)(?![\w-])/';

    private const DARK_PATTERN = '/(?<![\w-])'.CssClass::PREFIX.'(dbg|dc|dbc)-([0-9a-f]{3}|[0-9a-f]{6})(?![\w-])/';

    public function __construct(
        Theme|Themes $theme = new Theme(),
    ) {
        $this->themes = Themes::of($theme);
    }

    public function getCss(string $html): string
    {
        $rules = [];

        preg_match_all(self::WIDTH_PATTERN, $html, $matches, \PREG_SET_ORDER);
        foreach ($matches as [$class, $number, $unit]) {
            $value = str_replace('_', '.', $number).('p' === $unit ? '%' : 'px');
            $rules[$class] = \sprintf(
                '.%s { width: %s !important; max-width: %s !important; }',
                $class,
                $value,
                'p' === $unit ? $value : '100%',
            );
        }

        preg_match_all(self::PADDING_PATTERN, $html, $matches, \PREG_SET_ORDER);
        foreach ($matches as [$class, $values]) {
            $rules[$class] = \sprintf(
                '.%s { padding: %s !important; }',
                $class,
                implode(' ', array_map(
                    static fn (string $value): string => '0' === $value ? '0' : $value.'px',
                    explode('-', $values),
                )),
            );
        }

        preg_match_all(self::HEIGHT_PATTERN, $html, $matches, \PREG_SET_ORDER);
        foreach ($matches as [$class, $height]) {
            $rules[$class] = \sprintf('.%1$s, .%1$s td { height: %2$spx !important; line-height: %2$spx !important; }', $class, $height);
        }

        // Not of the cells inside, not a line height: the content of the block (a button, a spacer) keeps its own
        preg_match_all(self::BOX_HEIGHT_PATTERN, $html, $matches, \PREG_SET_ORDER);
        foreach ($matches as [$class, $height]) {
            $rules[$class] = \sprintf('.%s { height: %spx !important; }', $class, $height);
        }

        preg_match_all(self::ALIGN_PATTERN, $html, $matches, \PREG_SET_ORDER);
        foreach ($matches as [$class, $align]) {
            $rules[$class] = \sprintf('.%s { text-align: %s !important; }', $class, $align);
        }

        if (str_contains($html, TableColumns::EQUAL_CLASS)) {
            // display: table, not block: a block does not hold the floats inside (a Button is a table align="left"),
            // a table holds them, and its width is with its padding
            $rules[TableColumns::EQUAL_CLASS] = \sprintf('.%s { display: table !important; width: 100%% !important; box-sizing: border-box !important; }', TableColumns::EQUAL_CLASS);
            $rules[TableColumns::GAP_CLASS] = \sprintf('.%s { display: none !important; }', TableColumns::GAP_CLASS);
        }
        preg_match_all('/(?<![\w-])'.CssClass::PREFIX.'emt-(\d+)(?![\w-])/', $html, $matches, \PREG_SET_ORDER);
        foreach ($matches as [$class, $top]) {
            $rules[$class] = \sprintf('.%s { margin-top: %spx !important; }', $class, $top);
        }

        if (str_contains($html, 'lp-table-cards')) {
            $rules['lp-table-cards'] = implode("\n", [
                '.lp-table-cards thead { display: none !important; }',
                '.lp-table-cards tr, .lp-table-cards td { display: block !important; width: 100% !important; box-sizing: border-box; }',
                '.lp-table-cards td { text-align: left !important; border-left: 0 !important; border-top: 0 !important; padding-top: 2px !important; padding-bottom: 2px !important; }',
                '.lp-table-cards tr { padding: 8px 0 !important; }',
                '.lp-table-cards tbody tr + tr, .lp-table-cards tfoot tr { border-top: 1px solid '.$this->themes->current()->color('border').' !important; }',
                // An empty cell is no line of a card; a row of the foot (the totals) stays a line: the name, the value
                '.lp-table-cards .lp-table-empty { display: none !important; }',
                '.lp-table-cards tfoot tr { display: table !important; width: 100% !important; padding: 0 !important; }',
                '.lp-table-cards tfoot td { display: table-cell !important; width: auto !important; padding-top: 8px !important; padding-bottom: 8px !important; }',
                '.lp-table-cards tfoot td:last-child { text-align: right !important; }',
                // font-size: 0 in its style: a message forwarded in Outlook loses display: none, the label was in every cell
                '.lp-table-label { display: inline !important; font-size: inherit !important; }',
            ]);
        }

        $css = [];
        if ([] !== $rules) {
            ksort($rules);
            $css[] = \sprintf(
                "@media only screen and (max-width: %dpx) {\n%s\n}",
                $this->themes->current()->mobileBreakpoint,
                implode("\n", $rules),
            );
        }

        return implode("\n", $css);
    }

    /**
     * The dark colors go to <head> as they are: [data-ogsb] of Outlook.com matches nothing when the e-mail is built.
     */
    public function getHeadCss(string $html): string
    {
        return self::darkCss($html);
    }

    /**
     * dark:background, dark:color, dark:border of the components: lp-dbg-000000 → the color in the dark mode.
     */
    private static function darkCss(string $html): string
    {
        preg_match_all(self::DARK_PATTERN, $html, $matches, \PREG_SET_ORDER);
        $rules = [];
        $outlook = [];
        foreach ($matches as [$class, $kind, $hex]) {
            [$property, $prefix] = match ($kind) {
                'dbg' => ['background-color', '[data-ogsb]'],
                'dc' => ['color', '[data-ogsc]'],
                default => ['border-color', '[data-ogsc]'],
            };
            $rules[$class] = \sprintf('.%s { %s: #%s !important; }', $class, $property, $hex);
            $outlook[$class] = \sprintf('%s .%s { %s: #%s !important; }', $prefix, $class, $property, $hex);
        }
        if ([] === $rules) {
            return '';
        }
        ksort($rules);
        ksort($outlook);

        return \sprintf("@media (prefers-color-scheme: dark) {\n%s\n}\n%s", implode("\n", $rules), implode("\n", $outlook));
    }
}
