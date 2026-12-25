<?php

namespace Typefoundry\Letterpress\Infrastructure\Markdown;

use Typefoundry\Letterpress\Syntax\SyntaxGuard;
use Typefoundry\Letterpress\TemplateSyntax;

/**
 * Markdown → HTML of an e-mail (<Markdown>), with league/commonmark (GitHub flavored when it can):
 * - the indentation of the text in the template is removed, or Markdown takes it for code;
 * - the substitutions of the mail service are guarded: Markdown would URL-encode [link]({{Url}});
 * - the tags get the classes of the built-in components: <p class="lp-text">, <h2 class="lp-heading lp-h2">,
 *   <a class="lp-link" target="_blank">, so the theme and the stylesheets apply to them.
 *
 * HTML in the text of the template is kept (allowHtml); the text of the data is escaped.
 */
final class MarkdownRenderer
{
    private const CLASSES = [
        // Inline code first: the code of a block is turned back below
        '/<code>/' => '<code class="lp-code-inline">',
        '/<pre><code[^>]*>/' => '<pre class="lp-code-block"><code>',
        '/<p>/' => '<p class="lp-text">',
        '/<h([1-6])>/' => '<h$1 class="lp-heading lp-h$1">',
        '/<a (?![^>]*\bclass=)/' => '<a class="lp-link" target="_blank" ',
        '/<hr\s*\/?>/' => '<hr class="lp-hr">',
        '/<img (?![^>]*\bclass=)/' => '<img class="lp-img lp-img-fluid" ',
    ];

    /** @var array<string, object> allowHtml → converter */
    private array $converters = [];

    public function __construct(
        private readonly SyntaxGuard $syntaxGuard = new SyntaxGuard(),
    ) {
    }

    /**
     * @param bool $allowHtml HTML in the text is kept: for the text of the template, not for the data
     */
    public function render(string $markdown, TemplateSyntax $syntax, bool $allowHtml = true): string
    {
        $guarded = $this->syntaxGuard->protect(self::dedent($markdown), $syntax);

        /** @var \Stringable $result */
        $result = $this->converter($allowHtml)->convert($guarded->html);
        $html = (string) preg_replace(array_keys(self::CLASSES), array_values(self::CLASSES), (string) $result);

        return $this->syntaxGuard->restore($html, $guarded);
    }

    /**
     * The common indentation of the lines removed: the text is indented as the template.
     */
    public static function dedent(string $text): string
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
        $indent = null;
        foreach ($lines as $line) {
            if ('' === trim($line)) {
                continue;
            }
            $length = strspn($line, " \t");
            $indent = null === $indent ? $length : min($indent, $length);
        }
        if (null === $indent || 0 === $indent) {
            return trim($text, "\n");
        }

        return trim(implode("\n", array_map(
            static fn (string $line): string => substr($line, min($indent, strspn($line, " \t"))),
            $lines,
        )), "\n");
    }

    private function converter(bool $allowHtml): object
    {
        $key = $allowHtml ? 'allow' : 'escape';
        if (!isset($this->converters[$key])) {
            $options = ['html_input' => $key, 'allow_unsafe_links' => false];
            $this->converters[$key] = match (true) {
                class_exists(\League\CommonMark\GithubFlavoredMarkdownConverter::class) => new \League\CommonMark\GithubFlavoredMarkdownConverter($options),
                class_exists(\League\CommonMark\CommonMarkConverter::class) => new \League\CommonMark\CommonMarkConverter($options),
                default => throw new \LogicException('<Markdown> requires "composer require league/commonmark"'),
            };
        }

        return $this->converters[$key];
    }
}
