<?php

namespace Typefoundry\Letterpress\Inspection\Lint;

use Typefoundry\Letterpress\Css\CssParser;
use Typefoundry\Letterpress\Syntax\SubstitutionAnalysis;
use Typefoundry\Letterpress\TemplateSyntax;

/**
 * Checks a built e-mail for what mail clients break:
 * - the size: Gmail clips an e-mail over 102 KB, the end with the unsubscribe link is hidden;
 * - CSS mail clients do not support: flex, grid, position, CSS variables, calc(), rem, @supports..., negative margins,
 *   gradients without a background color, :has(); hints for what only some show: shadows, rgba(), :hover, web fonts;
 *   with where it is found;
 * - tags mail clients remove or do not show: <script>, forms, <button>, <iframe>, <video>, <svg>, <link>, SVG images;
 * - images without alt or width, relative URLs of images and links, links without href;
 * - @media without <head>: the media queries are dropped with it;
 * - no unsubscribe link of the mail service, no preview text;
 * - the blocks of the substitutions not closed, substitutions in an e-mail of "none";
 * - a <style> over 16 KB (Gmail drops it), a background image without a color, an image wider than the e-mail;
 * - Lorem ipsum and TODO left in the text.
 */
final class EmailLinter
{
    /** Gmail clips an e-mail over it */
    public const GMAIL_CLIP_BYTES = 102 * 1024;
    private const SIZE_WARNING_BYTES = 90 * 1024;
    /** Gmail drops a <style> over it, by the reports of the e-mail developers */
    private const GMAIL_STYLE_BYTES = 16 * 1024;
    /** An image wider than it is wider than the e-mail: 600 px and a little */
    private const MAX_IMAGE_WIDTH = 640;

    /**
     * pattern of a declaration → what mail clients do with it.
     */
    private const UNSUPPORTED_CSS = [
        '/(?:^|;)\s*display\s*:\s*(?:inline-)?flex\b/i' => 'display: flex is not supported by Outlook and most mail clients: use <Row> and <Column>',
        '/(?:^|;)\s*display\s*:\s*(?:inline-)?grid\b/i' => 'display: grid is not supported by Outlook and most mail clients: use <Row> and <Column>',
        '/(?:^|;)\s*(?:row-|column-)?gap\s*:/i' => 'gap works with flex and grid only, which mail clients do not support: use the padding of <Column>',
        '/(?:^|;)\s*position\s*:\s*(?:absolute|fixed|sticky)\b/i' => 'position is removed by Gmail and Outlook',
        '/\bvar\(\s*--/i' => 'CSS variables are not supported by Gmail and Outlook: use the colors of the theme',
        '/(?:^|;)\s*(?:transform|transition|animation)\s*:/i' => 'transform, transition and animation are ignored by most mail clients',
        '/(?:^|;)\s*float\s*:(?!\s*none)/i' => 'float is ignored by Outlook: use <Row> and <Column>',
        '/(?:^|;)\s*(?:object-fit|aspect-ratio)\s*:/i' => 'object-fit and aspect-ratio are not supported by Outlook and Gmail: give the image its width and height',
        '/\boklch\(|\boklab\(|\bcolor-mix\(/i' => 'oklch(), oklab() and color-mix() are not supported by mail clients: use hex colors',
        '/(?:^|;)\s*margin(?:-(?:top|right|bottom|left))?\s*:[^;]*(?<![\w.])-\d*\.?\d/i' => 'A negative margin is ignored by Outlook and some webmails: the blocks do not overlap there',
    ];

    /**
     * pattern of a declaration → a hint: it is fine as a decoration, but some mail clients do not show it.
     */
    private const PARTIAL_CSS = [
        '/(?:^|;)\s*(?:box|text)-shadow\s*:\s*+(?!none\b)/i' => 'box-shadow and text-shadow are not shown by Outlook and Gmail: the design must not need them',
    ];

    /**
     * In style="" only: in <style> they are for the clients that apply it (@media, the dark mode), which support them.
     */
    private const PARTIAL_INLINE_CSS = [
        '/\b(?:rgba|hsla)\(|#[0-9a-f]{8}\b|#[0-9a-f]{4}(?![0-9a-f])/i' => 'A color with transparency (rgba(), #rrggbbaa): Outlook does not support it and drops the color',
    ];

    /** pattern of a selector of <style> → [level, message]: the rule is kept in <head>, it cannot be inlined */
    private const SELECTORS = [
        '/:has\(/i' => [EmailWarning::WARNING, ':has() is not supported by Gmail and Outlook: the rule does nothing there'],
        '/:(?:hover|focus|active|focus-visible)\b/i' => [EmailWarning::INFO, ':hover and :focus work in Apple Mail and some webmails only, not in Outlook and the Gmail apps: the e-mail must look complete without them'],
    ];

    /**
     * In style="" only: in <style> they are rules for phones (@media), and the mail clients that apply @media support them.
     */
    private const UNSUPPORTED_INLINE_CSS = [
        '/\b(?:calc|min|max|clamp)\(/i' => 'calc(), min(), max() and clamp() are not supported by Outlook and old Gmail: use px or %',
        '/\d(?:rem|vh|vw|vmin|vmax|dvh|svh)\b/i' => 'rem, vh and vw are not supported by Outlook: use px',
    ];

    /** pattern → what mail clients do with this at-rule of <style> */
    private const UNSUPPORTED_AT_RULES = [
        '/@(?:supports|container|layer)\b[^{]*/i' => '@supports, @container and @layer are not supported by Gmail: it drops the whole <style>',
        '/@import\b[^;]*/i' => '@import is not supported by Gmail and Outlook: use <Font> for fonts, put the CSS into the stylesheets of the engine',
        '/@keyframes\b[^{]*/i' => '@keyframes: animations play in Apple Mail and iOS only, the others show the first frame',
    ];

    /** pattern of a tag → [level, message, hint] */
    private const UNSUPPORTED_ELEMENTS = [
        '/<script\b[^>]*>/i' => [EmailWarning::ERROR, 'A <script>: mail clients remove it, some mark the e-mail as spam', 'Remove it.'],
        '/<(?:form|input|select|textarea)\b[^>]*>/i' => [EmailWarning::WARNING, 'A form: most mail clients do not send it or remove it', 'Link to a page with the form.'],
        '/<button\b[^>]*>/i' => [EmailWarning::WARNING, 'A <button>: it does nothing in an e-mail', 'Use <Button href="...">: a link that looks like a button.'],
        '/<(?:iframe|embed|object)\b[^>]*>/i' => [EmailWarning::ERROR, 'An <iframe>, <embed> or <object>: mail clients remove it', 'Link to the page, or put an image with a link.'],
        '/<(?:video|audio)\b[^>]*>/i' => [EmailWarning::WARNING, 'A <video> or <audio>: only Apple Mail plays it, the others show nothing', 'Use an image of the video with a link to it.'],
        '/<svg\b[^>]*>/i' => [EmailWarning::WARNING, 'An <svg>: Gmail and Outlook do not show it', 'Use a PNG image: <Img src="https://...png" width="..." alt="...">.'],
        '/<img\b[^>]*\ssrc\s*=\s*["\']?(?:data:image\/svg\+xml|[^"\'\s>?#]+\.svg(?:[?#"\'\s>]))[^>]*>/i' => [EmailWarning::WARNING, 'An SVG image: Gmail and Outlook do not show it, the alt text is shown instead', 'Use a PNG image (twice the size, for the retina screens).'],
        '/<link\b[^>]*rel\s*=\s*["\']?stylesheet[^>]*>/i' => [EmailWarning::WARNING, 'A <link rel="stylesheet">: Gmail and Outlook do not load it', 'Put the file into <Style href="..."> of the <Head>, or into the CSS of the theme: it is inlined.'],
    ];

    /** Of every template engine: {{ }}, {% %}, $name, *|X|* of Mailchimp */
    private const SUBSTITUTION_PATTERN = '/\{\{|\{%|\$!?\{?[a-zA-Z_]|\*\|[^|*]+\|\*/';
    private const ABSOLUTE_URL_PATTERN = '#^(?:https?:|mailto:|tel:|cid:|data:|//)#i';

    /**
     * @param bool $mediaDropped the CSS has @media, but the e-mail has no <head> to keep it in
     *
     * @return list<EmailWarning>
     */
    public function lint(string $html, TemplateSyntax $syntax, bool $mediaDropped = false): array
    {
        $warnings = [];
        // The same message is counted; its hint is of the first one: where it is found
        $add = static function (string $level, string $message, string $hint = '') use (&$warnings): void {
            $key = $level."\0".$message;
            $warnings[$key] = isset($warnings[$key])
                ? new EmailWarning($level, $message, $warnings[$key]->hint, $warnings[$key]->count + 1)
                : new EmailWarning($level, $message, $hint);
        };

        $size = \strlen($html);
        if ($size > self::GMAIL_CLIP_BYTES) {
            $add(EmailWarning::ERROR, \sprintf('The e-mail is %s: Gmail clips an e-mail over 102 KB and hides its end with the unsubscribe link', self::kilobytes($size)), 'Make it shorter, move long content to a page, optimize the CSS.');
        } elseif ($size > self::SIZE_WARNING_BYTES) {
            $add(EmailWarning::WARNING, \sprintf('The e-mail is %s, Gmail clips it over 102 KB', self::kilobytes($size)), 'The substitutions make it longer when it is sent.');
        }

        $this->lintCss($html, $add);
        $this->lintElements($html, $add);
        $this->lintImages($html, $add);
        $this->lintLinks($html, $add);
        $this->lintSubstitutions($html, $syntax, $add);
        $this->lintLayout($html, $add);
        $this->lintDraft($html, $add);

        if ($mediaDropped) {
            $add(EmailWarning::WARNING, 'The CSS has @media rules, but the e-mail has no <head>: they are dropped', 'Use <Html> and <Head>, or the mobile styles do not work.');
        }

        if (1 !== preg_match(self::unsubscribePattern($syntax), $html)) {
            $add(
                EmailWarning::INFO,
                'No unsubscribe link: the mail service adds its own unsubscribe block at the end of the e-mail, or refuses it',
                'Put the link where it must be, its URL is email_unsubscribe_url() in Twig, $letterpress->unsubscribeUrl() in Blade.',
            );
        }

        if (!str_contains($html, 'lp-preview')) {
            // A fragment, without <html>: the whole e-mail is needed for the preview text too
            $add(EmailWarning::INFO, 'No preview text: mail clients show the beginning of the e-mail next to the subject', 1 === preg_match('/<html[\s>]/i', $html)
                ? 'Add <Preview> as the first thing in <Body>.'
                : 'The e-mail is a fragment, without <html>: wrap it into <Html>, <Head> and <Body>, and put <Preview> first in the body.');
        }

        return array_values($warnings);
    }

    /**
     * Before the CSS is inlined: what the inliner removes without a word, so lint() of the built e-mail cannot see it.
     * - @import in a <style> of the template or in the CSS of the engine: the font or the stylesheet is not loaded.
     *
     * @param string $css the CSS of the engine (the theme, <Style>, Tailwind)
     *
     * @return list<EmailWarning>
     */
    public function lintSource(string $html, string $css = ''): array
    {
        $warnings = [];
        preg_match_all('#<style[^>]*>(.*?)</style>#is', $html, $blocks);
        foreach ([...array_map(static fn (string $block): array => [$block, '<style> of the template'], $blocks[1]), [$css, 'the CSS of the engine']] as [$source, $where]) {
            if (1 === preg_match('/@import\b[^;]*/i', $source, $match)) {
                $warnings[] = new EmailWarning(
                    EmailWarning::WARNING,
                    '@import is removed from the e-mail: Gmail and Outlook do not load it, so the inliner drops it',
                    \sprintf('Found in %s: %s. For a font, use <Font> or the fonts of the theme; put a stylesheet into <Style href> or the CSS of the theme.', $where, trim($match[0])),
                );
            }
        }

        return $warnings;
    }

    /**
     * @param callable(string, string, string=): void $add
     */
    private function lintCss(string $html, callable $add): void
    {
        // [declarations, where they are, inline]
        $found = [];
        preg_match_all('/<([a-z][a-z0-9]*)\b[^>]*\sstyle\s*=\s*"([^"]*)"/i', $html, $styles, \PREG_SET_ORDER);
        foreach ($styles as [, $tag, $style]) {
            $found[] = [$style, \sprintf('<%s style="%s">', strtolower($tag), self::shorten($style)), true];
        }
        preg_match_all('#<style[^>]*>(.*?)</style>#is', $html, $blocks);
        foreach ($blocks[1] as $block) {
            foreach (CssParser::rules($block) as ['selectors' => $selector, 'declarations' => $declarations]) {
                $found[] = [$declarations, \sprintf('<style>: %s { %s }', self::shorten(trim($selector)), self::shorten(trim($declarations))), false];
                foreach (self::SELECTORS as $pattern => [$level, $message]) {
                    if (1 === preg_match($pattern, $selector)) {
                        $add($level, $message, \sprintf('Found: <style>: %s', self::shorten(trim($selector))));
                    }
                }
            }
            foreach (self::UNSUPPORTED_AT_RULES as $pattern => $message) {
                if (1 === preg_match($pattern, $block, $match)) {
                    $add(EmailWarning::WARNING, $message, \sprintf('Found: %s', trim($match[0])));
                }
            }
        }

        foreach ($found as [$declaration, $where, $inline]) {
            $declaration = html_entity_decode($declaration, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
            $patterns = $inline ? [...self::UNSUPPORTED_CSS, ...self::UNSUPPORTED_INLINE_CSS] : self::UNSUPPORTED_CSS;
            foreach ($patterns as $pattern => $message) {
                if (1 === preg_match($pattern, $declaration)) {
                    $add(EmailWarning::WARNING, $message, \sprintf('Found: %s', $where));
                }
            }
            $hints = $inline ? [...self::PARTIAL_CSS, ...self::PARTIAL_INLINE_CSS] : self::PARTIAL_CSS;
            foreach ($hints as $pattern => $message) {
                if (1 === preg_match($pattern, $declaration)) {
                    $add(EmailWarning::INFO, $message, \sprintf('Found: %s', $where));
                }
            }
            // A background image alone: Outlook (no VML) and the clients with the images off show no background
            if (1 === preg_match('/(?:^|;)\s*background(?:-image)?\s*:[^;]*\burl\(/i', $declaration)
                && 1 !== preg_match('/(?:^|;)\s*background-color\s*:|(?:^|;)\s*background\s*:[^;]*(?:#[0-9a-f]{3,6}\b|\brgb\()/i', $declaration)
            ) {
                $add(EmailWarning::WARNING, 'A background image without a background-color: Outlook and the mail clients with the images off show no background', \sprintf('Give a background-color close to the image, the text stays readable on it. Found: %s', $where));
            }
            // A gradient alone: Gmail and Outlook show no background at all
            if (1 === preg_match('/\b(?:repeating-)?(?:linear|radial|conic)-gradient\(/i', $declaration)
                && 1 !== preg_match('/(?:^|;)\s*background-color\s*:|(?:^|;)\s*background\s*:[^;]*#[0-9a-f]{3,6}\b(?![^;]*gradient)/i', $declaration)
            ) {
                $add(EmailWarning::WARNING, 'A gradient without a background-color: Gmail and Outlook show no background', \sprintf('Give a background-color of the same tone before it. Found: %s', $where));
            }
        }

        $this->lintFonts($found, $add);
    }

    /**
     * A web font of @font-face is shown by Apple Mail and iOS; Gmail and Outlook take the next font of the list, and a list
     * of the web font alone gives Times New Roman there. A web font with a fallback is fine: no hint, every theme has one.
     *
     * @param list<array{string, string, bool}>       $found
     * @param callable(string, string, string=): void $add
     */
    private function lintFonts(array $found, callable $add): void
    {
        $faces = [];
        foreach ($found as [$declarations, $where, $inline]) {
            if (!$inline && str_starts_with($where, '<style>: @font-face') && 1 === preg_match('/font-family\s*:\s*["\']?([^"\';]+)/i', $declarations, $m)) {
                $faces[strtolower(trim($m[1]))] = trim($m[1]);
            }
        }
        if ([] === $faces) {
            return;
        }

        foreach ($found as [$declarations, $where]) {
            if (str_starts_with($where, '<style>: @font-face') || 1 !== preg_match('/(?:^|;)\s*font-family\s*:\s*([^;]+)/i', html_entity_decode($declarations, \ENT_QUOTES | \ENT_HTML5, 'UTF-8'), $m)) {
                continue;
            }
            $families = array_map(static fn (string $family): string => strtolower(trim($family, " \t\n\r\"'")), explode(',', $m[1]));
            if (1 === \count($families) && isset($faces[$families[0]])) {
                $add(EmailWarning::WARNING, 'A web font without a fallback: Gmail and Outlook show Times New Roman', \sprintf('Put a system font after it: font-family: \'%s\', Arial, sans-serif. Found: %s', $faces[$families[0]], $where));
            }
        }
    }

    /**
     * @param callable(string, string, string=): void $add
     */
    private function lintElements(string $html, callable $add): void
    {
        // Outside the conditional comments of Outlook: VML is fine there
        $html = (string) preg_replace('/<!--\[if[^\]]*\]>.*?<!\[endif\]-->/is', '', $html);
        foreach (self::UNSUPPORTED_ELEMENTS as $pattern => [$level, $message, $hint]) {
            if (1 === preg_match($pattern, $html, $match)) {
                $add($level, $message, trim($hint.' Found: '.self::shorten($match[0])));
            }
        }
    }

    /**
     * @param callable(string, string, string=): void $add
     */
    private function lintSubstitutions(string $html, TemplateSyntax $syntax, callable $add): void
    {
        if (TemplateSyntax::NONE === $syntax) {
            if (1 === preg_match('/\{\{\s*[#\/^]?[A-Za-z_][\w.]*\s*(?:\|[^{}]*)?\}\}|\*\|[A-Z_]+\|\*/', $html, $match)) {
                $add(EmailWarning::WARNING, 'A substitution in an e-mail without a template engine: the recipient sees it as it is', \sprintf('Give the template engine of the mail service: <Html syntax="...">. Found: %s', self::shorten($match[0])));
            }

            return;
        }
        foreach (SubstitutionAnalysis::of($html, $syntax)->problems as $problem) {
            $add(EmailWarning::ERROR, \sprintf('%s: the mail service refuses the template or sends its code as text', $problem), 'Close the block where it ends; a block opened in a loop is closed in it.');
        }
    }

    /**
     * @param callable(string, string, string=): void $add
     */
    private function lintLayout(string $html, callable $add): void
    {
        preg_match_all('#<style[^>]*>(.*?)</style>#is', $html, $blocks);
        foreach ($blocks[1] as $block) {
            if (\strlen($block) > self::GMAIL_STYLE_BYTES) {
                $add(EmailWarning::WARNING, \sprintf('A <style> of %s: Gmail drops a <style> over 16 KB, with the rules for phones and the dark mode', self::kilobytes(\strlen($block))), 'Fewer rules in <style>: the classes used once can be inline. The 16 KB are of the reports of the e-mail developers, Google does not publish it.');
            }
        }

        preg_match_all('/<img\b[^>]*>/i', $html, $images);
        foreach ($images[0] as $image) {
            $width = self::attribute($image, 'width');
            if (null === $width || !ctype_digit($width)) {
                $width = 1 === preg_match('/(?:^|[;\s])width\s*:\s*(\d+)px/i', (string) self::attribute($image, 'style'), $m) ? $m[1] : null;
            }
            if (null !== $width && (int) $width > self::MAX_IMAGE_WIDTH) {
                $add(EmailWarning::WARNING, \sprintf('An image of %d px: wider than the e-mail, Outlook shows it so and the page scrolls sideways', (int) $width), \sprintf('Give width="600" (or the width of the column) and the image twice as wide for the retina screens. Found: %s', self::shorten($image)));
            }
        }
    }

    /**
     * @param callable(string, string, string=): void $add
     */
    private function lintDraft(string $html, callable $add): void
    {
        // One pattern at a time: an alternation over a long <style> goes over the backtrack limit of PCRE
        $html = (string) preg_replace(['#<style\b[^>]*>.*?</style>#is', '#<script\b[^>]*>.*?</script>#is', '#<title\b[^>]*>.*?</title>#is', '#<!--.*?-->#s'], ' ', $html);
        // The tags as spaces: the text of two cells is not one word
        $text = html_entity_decode((string) preg_replace('/<[^>]*>/', ' ', $html), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        if (1 === preg_match('/\blorem ipsum\b|\b(?:TODO|FIXME|TBD)\b/i', $text, $match)) {
            $add(EmailWarning::WARNING, \sprintf('"%s" in the text: a draft is left in the e-mail', $match[0]), 'Write the text, or remove it.');
        }
    }

    private static function shorten(string $text): string
    {
        $text = (string) preg_replace('/\s+/', ' ', $text);

        return mb_strlen($text) > 80 ? mb_substr($text, 0, 77).'...' : $text;
    }

    /**
     * @param callable(string, string, string=): void $add
     */
    private function lintImages(string $html, callable $add): void
    {
        preg_match_all('/<img\b[^>]*>/i', $html, $images);
        foreach ($images[0] as $image) {
            // <Img> warns itself, with its src
            $component = 1 === preg_match('/\sclass="[^"]*\bee-img\b/', $image);
            if (!$component && 1 !== preg_match('/\salt\s*=/i', $image)) {
                $add(EmailWarning::WARNING, 'An image without alt', 'Give the text shown when images are off; alt="" for a decorative image.');
            }
            if (!$component && 1 !== preg_match('/\swidth\s*=/i', $image)) {
                $add(EmailWarning::WARNING, 'An image without the width attribute: Outlook shows it in its natural size', 'Give width="..." in px.');
            }
            $src = self::attribute($image, 'src');
            if (null === $src || '' === $src) {
                $add(EmailWarning::ERROR, 'An image without src');
            } elseif (!self::isAbsolute($src)) {
                $add(EmailWarning::ERROR, \sprintf('The image "%s" has a relative URL: it is not loaded in an e-mail', $src), 'Use an absolute URL: https://...');
            }
        }
    }

    /**
     * @param callable(string, string, string=): void $add
     */
    private function lintLinks(string $html, callable $add): void
    {
        preg_match_all('/<a\b[^>]*>/i', $html, $links);
        foreach ($links[0] as $link) {
            $href = self::attribute($link, 'href');
            if (null === $href || '' === trim($href) || '#' === trim($href)) {
                $add(EmailWarning::WARNING, 'A link without href', 'Give the address of the link.');
            } elseif (!self::isAbsolute($href) && !str_starts_with($href, '#')) {
                $add(EmailWarning::ERROR, \sprintf('The link "%s" has a relative URL: it does not open from an e-mail', $href), 'Use an absolute URL: url() instead of path() in Symfony.');
            }
        }
    }

    private static function isAbsolute(string $url): bool
    {
        // A substitution is filled when the e-mail is sent
        return 1 === preg_match(self::ABSOLUTE_URL_PATTERN, $url) || 1 === preg_match(self::SUBSTITUTION_PATTERN, $url);
    }

    private static function attribute(string $tag, string $name): ?string
    {
        if (1 !== preg_match('/\s'.$name.'\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $m)) {
            return null;
        }

        $value = '' !== ($m[1] ?? '') ? $m[1] : (('' !== ($m[2] ?? '')) ? $m[2] : ($m[3] ?? ''));

        return html_entity_decode($value, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
    }

    private static function kilobytes(int $bytes): string
    {
        return \sprintf('%.1f KB', $bytes / 1024);
    }

    /**
     * The unsubscribe link of the mail service the e-mail is built for: ${UnsubscribeUrl} of Unisender Go,
     * {{amazonSESUnsubscribeUrl}} of Amazon SES, {{{ pm:unsubscribe }}} of Postmark, *|UNSUB|* of Mailchimp.
     */
    private static function unsubscribePattern(TemplateSyntax $syntax): string
    {
        return match ($syntax) {
            TemplateSyntax::HANDLEBARS => '/\{\{\{?\s*(?:unsubscribe|unsubscribe_url|amazonSESUnsubscribeUrl)\s*\}/',
            TemplateSyntax::MUSTACHE => '/pm:unsubscribe/',
            TemplateSyntax::MAILCHIMP => '/\*\|UNSUB\|\*/i',
            default => '/UnsubscribeUrl/',
        };
    }
}
