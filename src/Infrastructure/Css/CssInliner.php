<?php

namespace Typefoundry\Letterpress\Infrastructure\Css;

use Pelago\Emogrifier\CssInliner as EmogrifierCssInliner;
use Pelago\Emogrifier\HtmlProcessor\CssToAttributeConverter;
use Typefoundry\Letterpress\Components\Main\Mso;
use Typefoundry\Letterpress\Css\CssParser;

/**
 * Moves the CSS into style="" of the tags (Emogrifier) and duplicates what Outlook needs as HTML attributes
 * (bgcolor, width, align...). The CSS of <style> tags of the template is inlined too; what cannot be inlined
 * (@media, :hover) stays in <style>.
 *
 * A full document stays a document, a fragment stays a fragment.
 */
final class CssInliner
{
    private const DOCUMENT_PATTERN = '/<html[\s>]/i';

    public function inline(string $html, string $css): string
    {
        $inliner = EmogrifierCssInliner::fromHtml($html)->inlineCss(self::usedRules($html, $css));
        CssToAttributeConverter::fromDomDocument($inliner->getDomDocument())->convertCssToVisualAttributes();

        $result = 1 === preg_match(self::DOCUMENT_PATTERN, $html) ? $inliner->render() : $inliner->renderBodyContent();

        return self::msoComments(self::msoLineHeightRule(self::doubleQuotedStyles(self::longHexColors($result))));
    }

    /**
     * mso-line-height-rule: exactly before a line-height in px of style="": Outlook for Windows (Word) takes the
     * line-height as a minimum otherwise, and makes the lines higher. It applies to the line-height of the same
     * style only, so it is inline, not in <head>, as MJML puts it.
     */
    public static function msoLineHeightRule(string $html): string
    {
        return (string) preg_replace_callback(
            '/(\sstyle\s*=\s*")([^"]*)"/i',
            static fn (array $m): string => 1 === preg_match('/(?:^|;)\s*line-height\s*:\s*[\d.]+px/i', $m[2]) && !str_contains($m[2], 'mso-line-height-rule')
                ? $m[1].'mso-line-height-rule: exactly; '.$m[2].'"'
                : $m[0],
            $html,
        );
    }

    /**
     * style='font-family: "Courier New"' → style="font-family: 'Courier New'": the DOM writes an attribute with a
     * double quote in single quotes, and the new Outlook (Outlook on the web) loses the class rules of such a tag (its
     * dark mode). Some versions of libxml write style="font-family: &quot;Courier New&quot;" instead: the same result.
     * A value with both quotes stays as it is.
     */
    public static function doubleQuotedStyles(string $html): string
    {
        return (string) preg_replace_callback(
            "/(\\sstyle\\s*=\\s*)(?:'([^']*)'|\"([^\"']*&quot;[^\"']*)\")/i",
            static fn (array $m): string => $m[1].'"'.str_replace(['"', '&quot;'], "'", $m[3] ?? $m[2]).'"',
            $html,
        );
    }

    /**
     * The CSS without the rules whose selectors want a class the HTML has not: they match nothing, and the inliner
     * spends its time on each rule (a query of the document). The at-rules (@media…) stay as they are, they are not
     * inlined. A class in :not(), :is()… is not wanted.
     */
    public static function usedRules(string $html, string $css): string
    {
        preg_match_all('/\sclass\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $html, $matches);
        $classes = array_flip(preg_split('/\s+/', html_entity_decode(implode(' ', [...$matches[1], ...$matches[2]]), \ENT_QUOTES | \ENT_HTML5)) ?: []);

        $result = '';
        foreach (CssParser::blocks($css) as [$prelude, $body]) {
            if (str_starts_with($prelude, '@')) {
                $result .= $prelude.' {'.$body."}\n";
                continue;
            }
            $selectors = array_filter(CssParser::selectors($prelude), static function (string $selector) use ($classes): bool {
                // Without what is in :not(), :is(), :where(): a class there is not wanted
                $wanted = (string) preg_replace('/:[\w-]+\((?:[^()]|\([^()]*\))*\)/', '', $selector);
                preg_match_all('/\.((?:\\\\.|[\w-])+)/', $wanted, $names);
                foreach ($names[1] as $name) {
                    if (!isset($classes[stripslashes($name)])) {
                        return false;
                    }
                }

                return true;
            });
            if ([] !== $selectors) {
                $result .= implode(', ', $selectors).' {'.$body."}\n";
            }
        }

        return $result;
    }

    /**
     * <lp-mso>…</lp-mso> → <!--[if mso]>…<![endif]-->: the content of <Mso>, its CSS inlined.
     */
    public static function msoComments(string $html): string
    {
        return str_replace([Mso::OPEN, Mso::CLOSE], ['<!--[if mso]>', '<![endif]-->'], $html);
    }

    /**
     * #fff → #ffffff in style="", bgcolor="", color="" and <style>: the CSS parser of the inliner shortens the colors,
     * and Outlook and some old mail clients read a 3-digit hex wrong, in a bgcolor above all.
     */
    public static function longHexColors(string $html): string
    {
        $expand = static fn (string $text): string => (string) preg_replace_callback(
            '/#([0-9a-f])([0-9a-f])([0-9a-f])(?![0-9a-f\w-])/i',
            static fn (array $m): string => '#'.$m[1].$m[1].$m[2].$m[2].$m[3].$m[3],
            $text,
        );

        // style="…", and style='…' when a value has double quotes: font-family: "Inter"
        $html = (string) preg_replace_callback(
            '/(\s(?:style|bgcolor|color)\s*=\s*)(?:"([^"]*)"|\'([^\']*)\')/i',
            static fn (array $m): string => isset($m[3]) ? $m[1]."'".$expand($m[3])."'" : $m[1].'"'.$expand($m[2]).'"',
            $html,
        );

        return (string) preg_replace_callback(
            '#(<style[^>]*>)(.*?)(</style>)#is',
            static fn (array $m): string => $m[1].$expand($m[2]).$m[3],
            $html,
        );
    }
}
