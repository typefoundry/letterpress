<?php

namespace Typefoundry\Letterpress\Syntax;

use Typefoundry\Letterpress\TemplateSyntax;

/**
 * Keeps the constructions of the sending template engine intact while the HTML goes through the DOM
 * (CSS inlining). The DOM breaks them in two ways:
 * - text between table rows (#foreach, {% for %}) is moved out of the table;
 * - href and src are URL-encoded: href="{{Url}}" becomes href="%7B%7BUrl%7D%7D".
 *
 * So before the DOM each construction is replaced by a placeholder of letters and digits, a directive in the text
 * by an HTML comment (it keeps its place in a table), and after the DOM the placeholders are replaced back.
 * A placeholder lost by the DOM is an error, not a silently broken e-mail.
 */
final class SyntaxGuard
{
    private const RAW_TEXT_TAGS = ['style', 'script', 'title', 'textarea'];

    private const TEXT = 0;
    private const TAG = 1;
    private const COMMENT = 2;
    private const RAW_TEXT = 3;

    public function protect(string $html, TemplateSyntax $syntax): GuardedHtml
    {
        $spans = self::finder($syntax)->find($html);
        if ([] === $spans) {
            return new GuardedHtml($html);
        }

        $prefix = 'lpph'.bin2hex(random_bytes(4)).'x';
        $output = '';
        $replacements = [];
        $bareTokens = [];

        $state = self::TEXT;
        $quote = null;
        $rawTextTag = '';
        $position = 0;

        foreach ($spans as $index => $span) {
            $segment = substr($html, $position, $span->offset - $position);
            [$state, $quote, $rawTextTag] = $this->track($segment, $state, $quote, $rawTextTag);
            $output .= $segment;

            $token = $prefix.$index.'x';
            if (self::TEXT === $state && $span->isDirective) {
                $placeholder = '<!--'.$token.'-->';
            } else {
                $placeholder = $token;
                if (self::TAG === $state && null === $quote) {
                    $bareTokens[] = $token;
                }
            }

            $replacements[$placeholder] = substr($html, $span->offset, $span->length);
            $output .= $placeholder;
            $position = $span->offset + $span->length;
        }

        return new GuardedHtml($output.substr($html, $position), $replacements, $bareTokens);
    }

    /**
     * @throws \RuntimeException a placeholder is lost
     */
    public function restore(string $html, GuardedHtml $guarded): string
    {
        if ([] === $guarded->replacements) {
            return $html;
        }

        foreach ($guarded->bareTokens as $token) {
            $html = (string) preg_replace('/'.$token.'(?:=""|=\'\')/', $token, $html);
        }

        $lost = [];
        foreach ($guarded->replacements as $placeholder => $original) {
            if (!str_contains($html, $placeholder)) {
                $lost[] = $original;
            }
        }
        if ([] !== $lost) {
            throw new \RuntimeException(\sprintf('Template engine constructions are lost while the CSS is inlined: %s', implode(', ', array_map(static fn (string $original): string => '"'.$original.'"', $lost))));
        }

        return strtr($html, $guarded->replacements);
    }

    /**
     * The placeholders of a text made from the guarded HTML → the constructions again.
     * A placeholder of a comment is its bare token there (HtmlToTextConverter); a lost one is not an error:
     * the attributes of the tags, but href, do not go to the text.
     */
    public function restoreText(string $text, GuardedHtml $guarded): string
    {
        $replacements = [];
        foreach ($guarded->replacements as $placeholder => $original) {
            $token = str_starts_with($placeholder, '<!--') ? substr($placeholder, 4, -3) : $placeholder;
            // The construction as the HTML has it: {{Name|a &quot;q&quot;}} is {{Name|a "q"}} in the text
            $replacements[$token] = html_entity_decode($original, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        }

        return [] === $replacements ? $text : strtr($text, $replacements);
    }

    public static function finder(TemplateSyntax $syntax): SpanFinderInterface
    {
        return match ($syntax) {
            TemplateSyntax::SIMPLE => CurlySpanFinder::simple(),
            TemplateSyntax::LIQUID => CurlySpanFinder::liquid(),
            TemplateSyntax::VELOCITY => new VelocitySpanFinder(),
            TemplateSyntax::HANDLEBARS, TemplateSyntax::MUSTACHE => new MustacheSpanFinder(),
            TemplateSyntax::MAILCHIMP => new MergeTagSpanFinder(),
            // No substitutions, but the mail service fills its own ones: ${UnsubscribeUrl}
            TemplateSyntax::NONE => new SystemSubstitutionSpanFinder(),
        };
    }

    /**
     * Where the HTML stops after the segment: in text, inside a tag (in a quoted value or not), in a comment,
     * in the content of <style> and the like.
     *
     * @return array{int, ?string, string}
     */
    private function track(string $segment, int $state, ?string $quote, string $rawTextTag): array
    {
        $length = \strlen($segment);

        for ($i = 0; $i < $length; ++$i) {
            $char = $segment[$i];

            switch ($state) {
                case self::TEXT:
                    if ('<' !== $char) {
                        break;
                    }
                    if ('<!--' === substr($segment, $i, 4)) {
                        $state = self::COMMENT;
                        $i += 3;
                    } elseif (1 === preg_match('/\G<\/?([a-zA-Z][a-zA-Z0-9]*)/', $segment, $m, 0, $i)) {
                        $state = self::TAG;
                        $rawTextTag = '/' === $segment[$i + 1] ? '' : strtolower($m[1]);
                        $i += \strlen($m[0]) - 1;
                    }
                    break;

                case self::TAG:
                    if (null !== $quote) {
                        if ($char === $quote) {
                            $quote = null;
                        }
                    } elseif ('"' === $char || "'" === $char) {
                        $quote = $char;
                    } elseif ('>' === $char) {
                        $state = \in_array($rawTextTag, self::RAW_TEXT_TAGS, true) ? self::RAW_TEXT : self::TEXT;
                    }
                    break;

                case self::COMMENT:
                    if ('-->' === substr($segment, $i, 3)) {
                        $state = self::TEXT;
                        $i += 2;
                    }
                    break;

                case self::RAW_TEXT:
                    $closing = '</'.$rawTextTag;
                    if ($i + \strlen($closing) <= $length
                        && 0 === substr_compare($segment, $closing, $i, \strlen($closing), true)
                    ) {
                        $state = self::TAG;
                        $rawTextTag = '';
                        ++$i;
                    }
                    break;
            }
        }

        return [$state, $quote, $rawTextTag];
    }
}
