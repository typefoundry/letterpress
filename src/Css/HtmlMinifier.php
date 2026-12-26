<?php

namespace Typefoundry\Letterpress\Css;

/**
 * Makes a built e-mail smaller, Gmail clips it over 102 KB:
 * - whitespace runs become one space, whitespace around block tags is removed;
 * - comments are removed, but the conditional ones of Outlook (<!--[if mso]>, <![endif]-->);
 * - <pre> and <textarea> are kept as they are, the CSS of <style> and of style="" is compacted;
 * - the classes of the components (lp-row, lp-text…) no CSS of the e-mail names are removed: the inliner has read them.
 * The text and the constructions of the template engines are kept: a space between inline tags stays.
 */
final class HtmlMinifier
{
    private const BLOCK_TAGS = 'html|head|body|meta|title|link|style|table|thead|tbody|tfoot|tr|td|th|div|p|h[1-6]|ul|ol|li|hr|br|center|blockquote|pre|section|header|footer|v:rect|v:fill|v:textbox|o:\w+|xml|noscript';

    /**
     * @param bool $compactAttributes false: the whitespace only, the classes and the style="" stay as the components wrote them
     */
    public function __construct(private readonly bool $compactAttributes = true)
    {
    }

    /** Read in the built e-mail: the preview text and the tables of data, by the checks */
    private const KEPT_CLASSES = ['lp-preview', 'lp-table'];

    /**
     * @param string $also HTML put into the e-mail later (<Raw>): its <style> may name the classes too
     */
    public function minify(string $html, string $also = ''): string
    {
        $css = $this->compactAttributes ? self::cssOf($html.$also) : '';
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
        if ($this->compactAttributes) {
            $html = self::compactAttributes($html, $css);
        }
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

    /** The CSS of every <style>, the ones for Outlook in a conditional comment too */
    private static function cssOf(string $html): string
    {
        preg_match_all('#<style\b[^>]*>(.*?)</style>#is', $html, $styles);

        return implode("\n", $styles[1]);
    }

    private static function compactAttributes(string $html, string $css): string
    {
        preg_match_all('/lp-[\w-]+/', $css, $named);
        $kept = array_flip([...self::KEPT_CLASSES, ...$named[0]]);
        // [class*="…"] may mean any of them
        $removes = 1 !== preg_match('/\[\s*class\b/i', $css);

        return preg_replace_callback(
            '#<[a-z][\w:-]*(?:\s+[^\s"\'=<>]++(?:\s*=\s*(?:"[^"]*+"|\'[^\']*+\'))?)*+\s*/?>#i',
            static function (array $tag) use ($kept, $removes): string {
                $html = $tag[0];
                if ($removes && str_contains($html, 'lp-')) {
                    $html = (string) preg_replace_callback('/\sclass="([^"]*)"/', static function (array $m) use ($kept): string {
                        $classes = (string) preg_replace_callback(
                            '/(?<!\S)lp-[\w-]+(?!\S)\s*/',
                            static fn (array $class): string => isset($kept[trim($class[0])]) ? $class[0] : '',
                            $m[1],
                        );
                        if ($classes === $m[1]) {
                            return $m[0];
                        }

                        return '' === trim($classes) ? '' : ' class="'.trim($classes).'"';
                    }, $html);
                }

                return (string) preg_replace_callback('/\sstyle="([^"]*)"/', static fn (array $m): string => ' style="'.self::compactStyle($m[1]).'"', $html);
            },
            $html,
        ) ?? $html;
    }

    /**
     * "color: red; margin: 0;" → "color:red;margin:0". A string, url() and a construction of a template engine may
     * hold ": " and "; " of their own: such a style is kept.
     */
    private static function compactStyle(string $style): string
    {
        $style = html_entity_decode($source = $style, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        if (1 === preg_match('/[{}\[\]<>$#%*|]{2}|[{}\[\]<>|$]|url\(|"[^"]*[:;][^"]*"|\'[^\']*[:;][^\']*\'/i', $style)) {
            return $source;
        }
        $source = (string) preg_replace('/\s*([:;])\s+/', '$1', trim($source));

        // The ";" of &quot; at the end is not the one of the declaration
        return (string) preg_replace('/(?<!&quot)(?<!&apos)(?<!&#39)(?<!&#039);$/', '', $source);
    }

    private static function minifyCss(string $css): string
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
        $css = (string) preg_replace('/\s+/', ' ', $css);
        $css = (string) preg_replace('/\s*([{};:,>])\s*/', '$1', $css);

        $css = trim(str_replace(';}', '}', $css));

        // "}}" of a @media: Outlook.com and the Outlook apps drop every rule after it, a space in it is enough
        // (github.com/hteumeuleu/email-bugs/issues/92). Not the one of {{Name}}, a variable of the mail service
        return (string) preg_replace('/\{\{.*?\}\}(*SKIP)(*FAIL)|\}(?=\})/s', '} ', $css);
    }
}
