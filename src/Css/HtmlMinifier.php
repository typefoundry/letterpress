<?php

namespace Typefoundry\Letterpress\Css;

/**
 * Makes a built e-mail smaller, Gmail clips it over 102 KB:
 * - whitespace runs become one space, whitespace around block tags is removed;
 * - comments are removed, but the conditional ones of Outlook (<!--[if mso]>, <![endif]-->);
 * - <pre> and <textarea> are kept as they are, the CSS of <style> is compacted.
 * The text and the constructions of the template engines are kept: a space between inline tags stays.
 */
final class HtmlMinifier
{
    private const BLOCK_TAGS = 'html|head|body|meta|title|link|style|table|thead|tbody|tfoot|tr|td|th|div|p|h[1-6]|ul|ol|li|hr|br|center|blockquote|pre|section|header|footer|v:rect|v:fill|v:textbox|o:\w+|xml|noscript';

    public function minify(string $html): string
    {
        $kept = [];
        $keep = static function (array $m) use (&$kept): string {
            $key = "\x00min".\count($kept)."\x00";
            $kept[$key] = $m[0];

            return $key;
        };

        // As they are: preformatted text and the conditional comments of Outlook
        $html = (string) preg_replace_callback('#<(pre|textarea)\b.*?</\1>#is', $keep, $html);
        // First the parts of <!--[if !mso]><!-->...<!--<![endif]-->: its content is HTML for the other clients
        $html = (string) preg_replace_callback('#<!--\[if[^\]]*\]><!-->|<!--<!\[endif\]-->#i', $keep, $html);
        $html = (string) preg_replace_callback('#<!--\[if[^\]]*\]>.*?<!\[endif\]-->#is', $keep, $html);

        // The CSS of <style>: compacted
        $html = (string) preg_replace_callback(
            '#(<style\b[^>]*>)(.*?)(</style>)#is',
            static fn (array $m): string => $m[1].self::minifyCss($m[2]).$m[3],
            $html,
        );

        // Other comments: removed
        $html = (string) preg_replace('/<!--.*?-->/s', '', $html);

        $html = (string) preg_replace('/\s+/', ' ', $html);
        $html = (string) preg_replace('#\s*(</?(?:'.self::BLOCK_TAGS.')\b[^>]*>)\s*#i', '$1', $html);
        // Between two conditional comments: nothing. Between the inline-block columns of a row
        // (</div><!--[if mso]></td><![endif]--> <!--[if mso]><td><![endif]--><div) a space is a character, which
        // pushes the last column under the others where the font-size: 0 of the row is lost (the new Outlook)
        $html = (string) preg_replace_callback(
            "/(\x00min\\d+\x00)\\s+(?=(\x00min\\d+\x00))/",
            static fn (array $m): string => str_starts_with($kept[$m[1]], '<!--') && str_starts_with($kept[$m[2]], '<!--') ? $m[1] : $m[0],
            $html,
        );

        return trim(strtr($html, $kept));
    }

    private static function minifyCss(string $css): string
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
        $css = (string) preg_replace('/\s+/', ' ', $css);
        $css = (string) preg_replace('/\s*([{};:,>])\s*/', '$1', $css);

        return trim(str_replace(';}', '}', $css));
    }
}
