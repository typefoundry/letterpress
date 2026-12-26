<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Component\PropsPipeline;
use Typefoundry\Letterpress\Highlight\CodeHighlighter;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;

/**
 * <Code>composer install</Code>: a piece of code in a line of text.
 * <Code language="php">…several lines…</Code>, <Code :code="snippet" />, <Code block>: a block of code, the line
 * breaks and spaces kept, wrapped on narrow screens; with a language, highlighted in inline colors.
 *
 * A block when it has a language, a code="…", the block prop, or a line break in its content; in a line otherwise.
 * The common indentation of the lines of the content is removed.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Code')]
final class Code implements RendersHtml
{
    /** The code as a string, instead of the content: :code="snippet" */
    public ?string $code = null;

    /** twig, html, php, yaml, bash, css, json; empty: no highlighting */
    public string $language = '';

    /** The colors of the highlighting: light | dark */
    public string $palette = 'light';

    /** A block of its own, even of one line */
    public bool $block = false;

    /** Rendered in a line: known after render() */
    private bool $inline = false;

    /**
     * Whether the props make it a block: the content is not known yet.
     */
    public function isBlockByProps(): bool
    {
        return $this->block || '' !== $this->language || null !== $this->code;
    }

    /**
     * In a line of text (after render()): no gap of the box around (Rendering\Stack).
     */
    public function isInline(): bool
    {
        return $this->inline;
    }

    public function render(RenderContext $context): string
    {
        $e = $context->e(...);
        $a = $context->attributes();

        $html = null === $this->code ? $context->children() : null;
        $this->inline = !$this->isBlockByProps() && !str_contains(trim((string) $html, "\n"), "\n");
        // The background of the theme, which the dark mode switches: not the one of a class of the code
        $themed = !$context->theme()->hasDarkMode() || \in_array(PropsPipeline::OWN_BACKGROUND, explode(' ', (string) $a->get('class', '')), true) ? '' : ' lp-code-bg';
        if ($this->inline) {
            return '<code '.$a->defaults(['class' => 'lp-code-inline'.$themed]).'>'.$html.'</code>';
        }

        if ($this->language) {
            $code = $this->code ?? self::text((string) $html);
            $colors = CodeHighlighter::palette($this->palette);

            return '<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" '.$a->defaults(['class' => 'lp-code-highlight']).'>'."\n"
                .'        <tr>'."\n"
                .'            <td bgcolor="'.$e($colors['background']).'" style="padding: 14px 16px; border: 1px solid '.$e($colors['border']).'; border-radius: 8px; background-color: '.$e($colors['background']).';">'."\n"
                .'                <pre style="margin: 0; font-family: Menlo, Consolas, \'Courier New\', monospace; font-size: 13px; line-height: 20px; white-space: pre-wrap; word-break: break-word; color: '.$e($colors['color']).';"><code style="font-family: Menlo, Consolas, \'Courier New\', monospace;">'.CodeHighlighter::inline($code, $this->language, $this->palette).'</code></pre>'."\n"
                .'            </td>'."\n"
                .'        </tr>'."\n"
                .'    </table>';
        }

        return '<pre '.$a->defaults(['class' => 'lp-code-block'.$themed]).'><code>'.$e($this->code ?? self::text((string) $html)).'</code></pre>';
    }

    /**
     * The content between the tags as the code it shows: <div> written there is code, not HTML.
     */
    private static function text(string $html): string
    {
        return self::dedent(html_entity_decode($html, \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
    }

    /**
     * The content as it is written in the template: without the line break after the tag, the indentation of the
     * template and the spaces before the closing tag.
     */
    private static function dedent(string $code): string
    {
        $lines = explode("\n", rtrim(preg_replace('/^[ \t]*\n/', '', $code) ?? $code));
        $indents = array_map(static fn (string $line): int => \strlen($line) - \strlen(ltrim($line, " \t")), array_filter($lines, static fn (string $line): bool => '' !== trim($line)));
        $indent = [] === $indents ? 0 : min($indents);

        return implode("\n", array_map(static fn (string $line): string => substr($line, min($indent, \strlen($line) - \strlen(ltrim($line, " \t")))), $lines));
    }
}
