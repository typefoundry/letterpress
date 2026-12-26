<?php

namespace Typefoundry\Letterpress\Css;

/**
 * word-break: break-word for the text with a word longer than a phone may be wide: a link written out, a key, a long
 * German compound. One such word makes the tables around it, and the whole e-mail, wider than the screen. The property
 * is in the style="" of the element of that text only: a cell of a table with it may become narrower than its price or
 * its date, so the other texts do not get it.
 */
final class LongWords
{
    /** Characters without a place to break; a Chinese or a Japanese text breaks anywhere, a hyphen too */
    private const WORD_PATTERN = '/[^\s\x{200B}\x{AD}\-\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}]{21}/u';

    /** The constructions of a template engine, guarded (SyntaxGuard): their length is not the one of the text */
    private const PLACEHOLDER_PATTERN = '/lpph[0-9a-f]+x\d+x/';

    private const TOKENS_PATTERN = '~<!--.*?-->|<(style|script|title|pre|textarea)\b.*?</\1\s*>|</?[a-z][^\s>/]*(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>~is';

    private const VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];

    public static function breakable(string $html): string
    {
        if (false === preg_match_all(self::TOKENS_PATTERN, $html, $matches, \PREG_OFFSET_CAPTURE)) {
            return $html;
        }

        /** @var list<array{string, string, int}> $open name, tag, offset */
        $open = [];
        /** @var array<int, string> $found offset of the tag → the tag */
        $found = [];
        $end = 0;
        foreach ([...$matches[0], ['', \strlen($html)]] as [$tag, $offset]) {
            // A shorter text has no such word: most of them end here
            if ([] !== $open && $offset - $end > 20 && self::hasLongWord(substr($html, $end, $offset - $end))) {
                [, $parent, $place] = $open[array_key_last($open)];
                $found[$place] = $parent;
            }
            $end = $offset + \strlen($tag);
            if (1 !== preg_match('~^<(/?)([a-z][^\s>/]*)~i', $tag, $m)) {
                continue;
            }
            $name = strtolower($m[2]);
            if ('/' === $m[1]) {
                for ($i = \count($open) - 1; $i >= 0; --$i) {
                    if ($open[$i][0] === $name) {
                        $open = \array_slice($open, 0, $i);
                        break;
                    }
                }
            } elseif (!\in_array($name, self::VOID, true) && !str_ends_with($tag, '/>') && 1 !== preg_match('~</[^>]+>$~', $tag)) {
                $open[] = [$name, $tag, $offset];
            }
        }

        // From the end: the offsets before stay
        krsort($found);
        foreach ($found as $offset => $tag) {
            $html = substr_replace($html, self::withBreaks($tag), $offset, \strlen($tag));
        }

        return $html;
    }

    private static function hasLongWord(string $text): bool
    {
        $text = html_entity_decode((string) preg_replace(self::PLACEHOLDER_PATTERN, ' ', $text), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

        return 1 === preg_match(self::WORD_PATTERN, $text);
    }

    private static function withBreaks(string $tag): string
    {
        // Hidden, or the e-mail says itself how its words break
        if (1 === preg_match('/\sstyle\s*=\s*(["\'])(?:(?!\1).)*(?:word-break|overflow-wrap|word-wrap|display\s*:\s*none)/i', $tag)) {
            return $tag;
        }
        if (1 === preg_match('/\sstyle\s*=\s*["\']/i', $tag)) {
            return (string) preg_replace('/(\sstyle\s*=\s*["\'])/i', '$1word-break: break-word; ', $tag, 1);
        }

        return substr($tag, 0, -1).' style="word-break: break-word;">';
    }
}
