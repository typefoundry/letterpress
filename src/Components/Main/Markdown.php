<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\Box;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;
use Typefoundry\Letterpress\TemplateSyntax;

/**
 * <Markdown>
 *     ## Your order is on its way.
 *
 *     Hi **[[Name]]**, the courier will bring it in 3–5 days. [Track the parcel]([[TrackingUrl]]).
 * </Markdown>
 * or <Markdown :text="article.body" />.
 *
 * Markdown (GitHub flavored: tables, ~~strike~~, links) → HTML with the classes of the built-in components:
 * paragraphs are .lp-text, headings .lp-heading, links .lp-link... The indentation of the content is removed,
 * the substitutions of the mail service are kept, Twig works inside. Requires league/commonmark.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Markdown')]
final class Markdown implements RendersHtml
{
    public mixed $text = null;

    public function render(RenderContext $context): string
    {
        $a = $context->attributes();

        // The content between the tags is the template, :text="..." is the data
        $source = $context->children();
        $syntax = $context->hasSyntax() ? $context->syntax() : TemplateSyntax::NONE;
        $html = null !== $this->text
            ? self::neutralizeHtml($context, $context->markdown()->render((string) $this->text, TemplateSyntax::NONE, false))
            : $context->markdown()->render($source, $syntax, true);
        $html = self::boxColor($context, $html);
        if ($context->theme()->hasDarkMode()) {
            // As <Code>: the background of the theme, which the dark mode switches
            $html = (string) preg_replace('/<(code|pre) class="(lp-code-(?:inline|block))"/', '<$1 class="$2 lp-code-bg"', $html);
        }

        return '<div '.$a->defaults(['class' => 'lp-markdown']).'>'.$html.'</div>';
    }

    /**
     * Inside a box with a color (a dark <Section>, a colored <Column>) the paragraphs, the headings, the items and the
     * cells take it, as a <Text> and a <Heading h1> do: the color of the theme is inlined on them otherwise. A rule of
     * the stylesheet with !important (.note .lp-text { color: ... !important }) still wins.
     */
    private static function boxColor(RenderContext $context, string $html): string
    {
        $text = Box::text($context, '', '');
        if ('' === $text['style']) {
            return $html;
        }

        return (string) preg_replace_callback(
            '/<(p|h[1-6]|li|td|th)\b([^>]*)>/',
            static function (array $tag) use ($text): string {
                $attributes = $tag[2];
                if (1 === preg_match('/\sstyle="/', $attributes)) {
                    return $tag[0];
                }
                $attributes = '' === $text['class'] ? $attributes : (1 === preg_match('/\sclass="/', $attributes)
                    ? (string) preg_replace('/\sclass="([^"]*)"/', ' class="$1 '.$text['class'].'"', $attributes, 1)
                    : $attributes.' class="'.$text['class'].'"');

                return '<'.$tag[1].$attributes.' style="'.$text['style'].'">';
            },
            $html,
        );
    }

    /**
     * The data is Markdown first, then made safe for the template engine: neutralized before, its ** (Mailchimp) or
     * its # (Velocity) would not be Markdown any more. The text between the tags is neutralized (but the entities,
     * &#39; has a # too), the values of the attributes as well.
     */
    private static function neutralizeHtml(RenderContext $context, string $html): string
    {
        return (string) preg_replace_callback(
            '/(<[^>]*>)|([^<]+)/',
            static fn (array $part): string => '' !== $part[1]
                ? (string) preg_replace_callback('/="([^"]*)"/', static fn (array $value): string => '="'.$context->neutralize($value[1]).'"', $part[1])
                : (string) preg_replace_callback('/&#?\w+;|[^&]+|&/', static fn (array $text): string => '&' === $text[0][0] && \strlen($text[0]) > 1 ? $text[0] : $context->neutralize($text[0]), $part[2]),
            $html,
        );
    }
}
