<?php

namespace Typefoundry\Letterpress\Text;

/**
 * The text version of an e-mail from its HTML:
 * - paragraphs, headings, tables, lists are separated by empty lines, rows and items by line breaks,
 *   cells by spaces;
 * - a link is "text (url)", a button too; an image is its alt; a divider is a line of dashes;
 * - skipped: <head>, <style>, hidden elements (display: none, data-skip-in-text: the preview text),
 *   comments (the code for Outlook), except the placeholders of SyntaxGuard: they become substitutions again.
 */
final class HtmlToTextConverter
{
    private const SKIPPED = ['head', 'style', 'script', 'title', 'template', 'noscript'];
    private const PARAGRAPHS = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'table', 'ul', 'ol', 'address'];
    private const LINES = ['div', 'tr', 'section', 'header', 'footer', 'article', 'center', 'dt', 'dd'];

    private const HIDDEN_PATTERN = '/(?:^|;)\s*display\s*:\s*none/i';
    private const PLACEHOLDER_PATTERN = '/^lpph[0-9a-f]+x\d+x$/';

    /** A break between two blocks; breaks in a row, with spaces between them, become one, a paragraph wins */
    private const LINE = "\x01";
    private const PARAGRAPH = "\x02";
    private const BREAKS_PATTERN = "/[\x01\x02\\s]*[\x01\x02][\x01\x02\\s]*/";

    public function convert(string $html): string
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, \LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementsByTagName('body')->item(0) ?? $document->documentElement;
        if (null === $root) {
            return '';
        }

        return $this->normalize($this->children($root));
    }

    private function node(\DOMNode $node): string
    {
        if ($node instanceof \DOMText) {
            return (string) preg_replace('/\s+/u', ' ', $node->textContent);
        }
        if ($node instanceof \DOMComment) {
            $data = trim($node->data);

            return 1 === preg_match(self::PLACEHOLDER_PATTERN, $data) ? $data : '';
        }
        if (!$node instanceof \DOMElement) {
            return '';
        }

        $tag = strtolower($node->tagName);
        if (\in_array($tag, self::SKIPPED, true)
            || $node->hasAttribute('data-skip-in-text')
            || 1 === preg_match(self::HIDDEN_PATTERN, $node->getAttribute('style'))
        ) {
            return '';
        }

        return match ($tag) {
            'br' => "\n",
            'hr' => self::PARAGRAPH.str_repeat('-', 40).self::PARAGRAPH,
            'img' => trim($node->getAttribute('alt')),
            'a' => $this->link($node),
            'pre' => self::PARAGRAPH.rtrim($node->textContent).self::PARAGRAPH,
            'li' => self::LINE.'- '.trim($this->children($node)).self::LINE,
            'td', 'th' => ' '.$this->children($node).' ',
            default => match (true) {
                \in_array($tag, self::PARAGRAPHS, true) => self::PARAGRAPH.$this->children($node).self::PARAGRAPH,
                \in_array($tag, self::LINES, true) => self::LINE.$this->children($node).self::LINE,
                default => $this->children($node),
            },
        };
    }

    private function link(\DOMElement $link): string
    {
        $text = trim((string) preg_replace('/[\s\x01\x02]+/u', ' ', $this->children($link)));
        $href = trim($link->getAttribute('href'));

        if ('' === $href || str_starts_with($href, '#') || str_starts_with(strtolower($href), 'javascript:')) {
            return $text;
        }
        if (str_starts_with(strtolower($href), 'mailto:')) {
            $href = substr($href, 7);
        }
        if ('' === $text || $text === $href) {
            return $href;
        }

        return \sprintf('%s (%s)', $text, $href);
    }

    private function children(\DOMNode $node): string
    {
        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= $this->node($child);
        }

        return $text;
    }

    private function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);
        $text = (string) preg_replace_callback(
            self::BREAKS_PATTERN,
            static fn (array $m): string => str_contains($m[0], self::PARAGRAPH) ? "\n\n" : "\n",
            $text,
        );

        $lines = [];
        foreach (explode("\n", $text) as $line) {
            $lines[] = trim((string) preg_replace('/[ \t]+/', ' ', $line));
        }

        return trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }
}
