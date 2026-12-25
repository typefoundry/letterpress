<?php

namespace Typefoundry\Letterpress\Rendering;

use Typefoundry\Letterpress\Syntax\DataEscaper;

/**
 * The content of <Raw> through the processing of the e-mail untouched: marked by the component, taken out
 * before the CSS and the DOM (a comment keeps its place, in a table too), put back after the minifier.
 *
 * @internal
 */
final class RawBlocks
{
    private const START = '<!--lp-raw-start-->';

    private const END = '<!--lp-raw-end-->';

    /** @var list<string> */
    private array $blocks = [];

    public static function mark(string $html): string
    {
        return self::START.$html.self::END;
    }

    /**
     * The marked blocks → placeholder comments.
     */
    public function protect(string $html): string
    {
        if (!str_contains($html, self::START)) {
            return $html;
        }

        return (string) preg_replace_callback('/'.preg_quote(self::START, '/').'(.*?)'.preg_quote(self::END, '/').'/s', function (array $match): string {
            $this->blocks[] = $match[1];

            return '<!--lp-raw-'.(\count($this->blocks) - 1).'-->';
        }, $html);
    }

    /**
     * The placeholder comments → the blocks, for the text version.
     */
    public function restore(string $html): string
    {
        if ([] === $this->blocks) {
            return $html;
        }

        return (string) preg_replace_callback('/<!--lp-raw-(\d+)-->/', fn (array $match): string => DataEscaper::markersToHtml($this->blocks[(int) $match[1]] ?? ''), $html);
    }

    /**
     * The placeholder comments → tokens of text: the minifier removes the comments, not a text.
     */
    public function beforeMinify(string $html): string
    {
        return [] === $this->blocks ? $html : (string) preg_replace('/<!--lp-raw-(\d+)-->/', 'lp-raw-block-$1-lp', $html);
    }

    public function afterMinify(string $html): string
    {
        if ([] === $this->blocks) {
            return $html;
        }

        return (string) preg_replace_callback('/lp-raw-block-(\d+)-lp/', fn (array $match): string => DataEscaper::markersToHtml($this->blocks[(int) $match[1]] ?? ''), $html);
    }
}
