<?php

namespace Typefoundry\Letterpress\Inspection\Accessibility;

use Typefoundry\Letterpress\Inspection\Lint\EmailWarning;

/**
 * Checks a built e-mail for what makes it hard to read or to use with a screen reader:
 * - the contrast of the text with its background (WCAG 2: 4.5:1, 3:1 for large text), with the colors and
 *   backgrounds inherited from the parents, a bgcolor too;
 * - the language of <html>, the <title>;
 * - images without alt, an alt that is a file name, links with no text or a vague one ("click here");
 * - the order of the headings, layout tables a screen reader reads as data tables, text too small for phones.
 */
final class AccessibilityChecker
{
    /** Text of a link that says nothing without its context */
    private const VAGUE_LINKS = [
        'click here', 'here', 'read more', 'more', 'link', 'this', 'learn more',
        'здесь', 'тут', 'сюда', 'нажмите здесь', 'нажмите', 'подробнее', 'читать далее', 'ссылка', 'по ссылке', 'далее',
    ];

    /** Smaller text is hard to read on a phone; iOS enlarges it, breaking the layout */
    private const MIN_FONT_SIZE = 13;

    /** @var array<string, array<string, string>> the path of an element → its inline style; not the object id, PHP reuses it for the wrappers of the nodes */
    private array $styles = [];

    /**
     * @return list<EmailWarning>
     */
    public function check(string $html): array
    {
        $this->styles = [];
        $warnings = [];
        $add = static function (string $level, string $message, string $hint = '') use (&$warnings): void {
            $key = $level."\0".$message;
            $warnings[$key] = isset($warnings[$key])
                ? new EmailWarning($level, $message, $warnings[$key]->hint, $warnings[$key]->count + 1)
                : new EmailWarning($level, $message, $hint);
        };

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, \LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new \DOMXPath($document);
        $whole = 1 === preg_match('/<html[\s>]/i', $html);

        if ($whole) {
            $root = $xpath->query('//html')->item(0);
            if ($root instanceof \DOMElement && '' === trim($root->getAttribute('lang'))) {
                $add(EmailWarning::ERROR, 'No language on <html>: screen readers read the e-mail with the wrong pronunciation', 'Give <Html lang="ru">.');
            }
            $title = $xpath->query('//head/title')->item(0);
            if (null === $title || '' === trim($title->textContent)) {
                $add(EmailWarning::INFO, 'No <title>: a screen reader announces it when the e-mail opens in a browser', 'Give <Head title="...">: the subject.');
            }
        }

        $this->images($xpath, $add);
        $this->links($xpath, $add);
        $this->headings($xpath, $add);

        $layoutTables = 0;
        foreach ($xpath->query('//table') ?: [] as $table) {
            // A role of its own says what the table is (presentation, list of <List>, grid...): the screen reader
            // follows it. A <Table> (lp-table) or a table with a <caption> is a table of data on purpose, even
            // without a head: a list of key and value
            if (!$table instanceof \DOMElement || '' !== trim($table->getAttribute('role'))
                || \in_array('lp-table', preg_split('/\s+/', $table->getAttribute('class')) ?: [], true)) {
                continue;
            }
            $headers = $xpath->query('.//th | ./caption', $table);
            if (false === $headers || 0 === $headers->length) {
                ++$layoutTables;
            }
        }
        if ($layoutTables > 0) {
            $add(EmailWarning::WARNING, \sprintf('%d layout %s without role="presentation": screen readers read them as tables of data, cell by cell', $layoutTables, 1 === $layoutTables ? 'table' : 'tables'), 'Give role="presentation" to the tables that only lay out the e-mail; the components do.');
        }

        $this->text($xpath, $add);

        return array_values($warnings);
    }

    /**
     * @param callable(string, string, string=): void $add
     */
    private function images(\DOMXPath $xpath, callable $add): void
    {
        foreach ($xpath->query('//img') ?: [] as $image) {
            if (!$image instanceof \DOMElement || $this->isHidden($image)) {
                continue;
            }
            $src = $image->getAttribute('src');
            if (!$image->hasAttribute('alt')) {
                $add(EmailWarning::ERROR, 'An image without alt: a screen reader reads its file name', \sprintf('Give alt="..." to %s; alt="" for a decorative image.', self::shorten($src)));
            } elseif (1 === preg_match('/\.(?:png|jpe?g|gif|webp|svg)$|^(?:img|image|photo|dsc)[_-]?\d+/i', trim($image->getAttribute('alt')))) {
                $add(EmailWarning::WARNING, 'An image whose alt is a file name', \sprintf('alt="%s": say what the image shows.', $image->getAttribute('alt')));
            }
        }
    }

    /**
     * @param callable(string, string, string=): void $add
     */
    private function links(\DOMXPath $xpath, callable $add): void
    {
        foreach ($xpath->query('//a[@href]') ?: [] as $link) {
            if (!$link instanceof \DOMElement || $this->isHidden($link)) {
                continue;
            }
            $text = self::normalize($link->textContent);
            $alts = [];
            foreach ($xpath->query('.//img[@alt]', $link) ?: [] as $image) {
                if ($image instanceof \DOMElement) {
                    $alts[] = trim($image->getAttribute('alt'));
                }
            }
            $name = trim($text.' '.implode(' ', $alts).' '.$link->getAttribute('aria-label'));
            if ('' === $name) {
                $add(EmailWarning::ERROR, 'A link with no text: a screen reader reads its address', \sprintf('Give a text, or an alt to its image: %s', self::shorten($link->getAttribute('href'))));
            } elseif (\in_array(mb_strtolower(trim($name, " \t\n.!→»›")), self::VAGUE_LINKS, true)) {
                $add(EmailWarning::WARNING, 'A link that says nothing on its own', \sprintf('"%s": screen readers list the links without the text around; say where it leads: "Track the parcel".', $name));
            }
        }
    }

    /**
     * @param callable(string, string, string=): void $add
     */
    private function headings(\DOMXPath $xpath, callable $add): void
    {
        $levels = [];
        foreach ($xpath->query('//h1|//h2|//h3|//h4|//h5|//h6') ?: [] as $heading) {
            if ($heading instanceof \DOMElement && !$this->isHidden($heading)) {
                $levels[] = [(int) substr($heading->nodeName, 1), self::normalize($heading->textContent)];
            }
        }
        if ([] === $levels) {
            $add(EmailWarning::INFO, 'No headings: screen reader users move through an e-mail by its headings', 'Make the title a <Heading h1>, the sections <Heading h2>.');

            return;
        }
        $previous = 0;
        foreach ($levels as [$level, $text]) {
            if ($level > $previous + 1) {
                $add(EmailWarning::WARNING, \sprintf('A heading level is skipped: h%d after %s', $level, 0 === $previous ? 'the beginning' : 'h'.$previous), \sprintf('"%s": use the next level; the size is a matter of the styles.', self::shorten($text)));
            }
            $previous = $level;
        }
        if (\count(array_filter($levels, static fn (array $level): bool => 1 === $level[0])) > 1) {
            $add(EmailWarning::INFO, 'More than one h1', 'One h1, the title of the e-mail; the sections are h2.');
        }
    }

    /**
     * The contrast and the size of each visible text, with the styles of its parents.
     *
     * @param callable(string, string, string=): void $add
     */
    private function text(\DOMXPath $xpath, callable $add): void
    {
        $small = [];
        foreach ($xpath->query('//body//text()[normalize-space()]') ?: [] as $node) {
            $element = $node->parentNode;
            if (!$element instanceof \DOMElement || \in_array($element->nodeName, ['style', 'script', 'title'], true) || $this->isHidden($element)) {
                continue;
            }
            $text = self::normalize($node->textContent);
            // Spaces and invisible characters: nothing to read; emoji: drawn in their own colors
            if ('' === $text || 1 === preg_match('/^[\x{1F000}-\x{1FAFF}\x{FE0F}\x{200D}\s]+$/u', $text)) {
                continue;
            }

            $color = self::parseColor($this->inherited($element, 'color') ?? '#000000');
            $background = $this->background($element);
            $size = (float) ($this->inherited($element, 'font-size') ?? '16');
            $bold = $this->isBold($element);
            if (null !== $color) {
                $ratio = self::contrast($color, $background);
                $large = $size >= 24 || ($size >= 18.66 && $bold);
                $minimum = $large ? 3.0 : 4.5;
                if ($ratio < $minimum) {
                    $add(
                        $ratio < 3.0 ? EmailWarning::ERROR : EmailWarning::WARNING,
                        \sprintf('Low contrast %.1f:1, %s:1 is needed: %s on %s', $ratio, $large ? '3' : '4.5', self::hex($color), self::hex($background)),
                        \sprintf('"%s"%s. Darken the text or lighten the background, the colors of the theme.', self::shorten($text), $large ? ', large text' : ''),
                    );
                }
            }
            if ($size > 0 && $size < self::MIN_FONT_SIZE && mb_strlen($text) > 2) {
                $small[] = [$size, $text];
            }
        }

        // One for all the sizes: what to do is the same
        if ([] !== $small) {
            $px = static fn (float $size): string => rtrim(rtrim(number_format($size, 1), '0'), '.');
            $sizes = array_column($small, 0);
            $range = min($sizes) === max($sizes) ? $px(min($sizes)) : $px(min($sizes)).'–'.$px(max($sizes));
            foreach ($small as [, $text]) {
                $add(EmailWarning::INFO, \sprintf('Text of %spx: small for a phone', $range), \sprintf('"%s": 13px at least; iOS enlarges smaller text and may break the layout.', self::shorten($text)));
            }
        }
    }

    private function inherited(\DOMElement $element, string $property): ?string
    {
        for ($node = $element; $node instanceof \DOMElement; $node = $node->parentNode) {
            $value = $this->style($node)[$property] ?? null;
            if (null !== $value && 'inherit' !== $value) {
                return 'font-size' === $property ? (string) (float) $value : $value;
            }
        }

        return null;
    }

    /**
     * @return array{int, int, int}
     */
    private function background(\DOMElement $element): array
    {
        for ($node = $element; $node instanceof \DOMElement; $node = $node->parentNode) {
            $style = $this->style($node);
            $value = $style['background-color'] ?? (isset($style['background']) && 1 === preg_match('/#[0-9a-f]{3,8}\b|rgba?\([^)]*\)|\b(?:white|black)\b/i', $style['background'], $m) ? $m[0] : null);
            $value ??= '' !== $node->getAttribute('bgcolor') ? $node->getAttribute('bgcolor') : null;
            if (null !== $value && 'transparent' !== strtolower(trim($value))) {
                $color = self::parseColor($value);
                if (null !== $color) {
                    return $color;
                }
            }
        }

        // The mail clients show an e-mail on white
        return [255, 255, 255];
    }

    private function isBold(\DOMElement $element): bool
    {
        for ($node = $element; $node instanceof \DOMElement; $node = $node->parentNode) {
            if (\in_array($node->nodeName, ['b', 'strong', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'th'], true)) {
                return true;
            }
            $weight = $this->style($node)['font-weight'] ?? null;
            if (null !== $weight) {
                return 'bold' === $weight || 'bolder' === $weight || (int) $weight >= 600;
            }
        }

        return false;
    }

    private function isHidden(\DOMElement $element): bool
    {
        for ($node = $element; $node instanceof \DOMElement; $node = $node->parentNode) {
            $style = $this->style($node);
            if ('none' === ($style['display'] ?? null) || 'all' === ($style['mso-hide'] ?? null) || str_contains(' '.$node->getAttribute('class').' ', ' lp-preview ')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, string>
     */
    private function style(\DOMElement $element): array
    {
        $id = (string) $element->getNodePath();
        if (!isset($this->styles[$id])) {
            $style = [];
            foreach (explode(';', $element->getAttribute('style')) as $declaration) {
                if (str_contains($declaration, ':')) {
                    [$property, $value] = array_map('trim', explode(':', $declaration, 2));
                    $style[strtolower($property)] = strtolower(trim((string) preg_replace('/!\s*important/i', '', $value)));
                }
            }
            $this->styles[$id] = $style;
        }

        return $this->styles[$id];
    }

    /**
     * @return array{int, int, int}|null
     */
    public static function parseColor(string $value): ?array
    {
        $value = strtolower(trim($value));
        $named = ['white' => '#ffffff', 'black' => '#000000', 'red' => '#ff0000', 'gray' => '#808080', 'grey' => '#808080'];
        $value = $named[$value] ?? $value;
        if (1 === preg_match('/^#([0-9a-f]{3})$/', $value, $m)) {
            return [(int) hexdec($m[1][0].$m[1][0]), (int) hexdec($m[1][1].$m[1][1]), (int) hexdec($m[1][2].$m[1][2])];
        }
        if (1 === preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})(?:[0-9a-f]{2})?$/', $value, $m)) {
            return [(int) hexdec($m[1]), (int) hexdec($m[2]), (int) hexdec($m[3])];
        }
        if (1 === preg_match('/^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)/', $value, $m)) {
            return [(int) $m[1], (int) $m[2], (int) $m[3]];
        }

        return null;
    }

    /**
     * The contrast ratio of WCAG 2, 1 to 21.
     *
     * @param array{int, int, int} $a
     * @param array{int, int, int} $b
     */
    public static function contrast(array $a, array $b): float
    {
        $luminance = static function (array $rgb): float {
            $channel = static function (int $value): float {
                $value /= 255;

                return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            };

            return 0.2126 * $channel($rgb[0]) + 0.7152 * $channel($rgb[1]) + 0.0722 * $channel($rgb[2]);
        };
        [$lighter, $darker] = [max($luminance($a), $luminance($b)), min($luminance($a), $luminance($b))];

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /**
     * @param array{int, int, int} $rgb
     */
    private static function hex(array $rgb): string
    {
        return \sprintf('#%02x%02x%02x', ...$rgb);
    }

    private static function normalize(string $text): string
    {
        return trim((string) preg_replace('/[\s\x{00A0}\x{200B}-\x{200D}\x{FEFF}]+/u', ' ', $text));
    }

    private static function shorten(string $text): string
    {
        return mb_strlen($text) > 60 ? mb_substr($text, 0, 57).'...' : $text;
    }
}
