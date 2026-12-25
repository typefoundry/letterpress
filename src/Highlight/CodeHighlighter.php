<?php

namespace Typefoundry\Letterpress\Highlight;

/**
 * The syntax highlighting of code: Twig, Blade and HTML, PHP, YAML, shell, CSS, JSON. Of the documentation and of
 * <Code language="php">.
 *
 * Small regular-expression tokenizers, made for snippets, not a parser: the code is escaped and its tokens are
 * wrapped in <span class="t-...">, or in <span style="color: ..."> for an e-mail (inline()). Unknown languages are
 * only escaped.
 */
final class CodeHighlighter
{
    /** Language → its label in the header of a code block */
    public const LABELS = [
        'twig' => 'Twig', 'blade' => 'Blade', 'html' => 'HTML', 'php' => 'PHP', 'yaml' => 'YAML', 'yml' => 'YAML',
        'bash' => 'Terminal', 'shell' => 'Terminal', 'sh' => 'Terminal', 'css' => 'CSS', 'json' => 'JSON',
    ];

    /** The colors of an e-mail: GitHub light and dark */
    public const PALETTES = [
        'light' => [
            'background' => '#f6f8fa', 'color' => '#1f2328', 'border' => '#d1d9e0',
            't-comment' => '#6e7781', 't-str' => '#0a3069', 't-tag' => '#116329', 't-attr' => '#0550ae', 't-kw' => '#cf222e',
            't-fn' => '#8250df', 't-num' => '#0550ae', 't-var' => '#1f2328', 't-type' => '#953800', 't-punct' => '#6e7781',
            't-delim' => '#8250df', 't-prop' => '#0550ae', 't-attr-php' => '#8250df',
        ],
        'dark' => [
            'background' => '#0d1117', 'color' => '#e6edf3', 'border' => '#30363d',
            't-comment' => '#8b949e', 't-str' => '#a5d6ff', 't-tag' => '#7ee787', 't-attr' => '#79c0ff', 't-kw' => '#ff7b72',
            't-fn' => '#d2a8ff', 't-num' => '#79c0ff', 't-var' => '#e6edf3', 't-type' => '#ffa657', 't-punct' => '#8b949e',
            't-delim' => '#d2a8ff', 't-prop' => '#79c0ff', 't-attr-php' => '#d2a8ff',
        ],
    ];

    private const TWIG_KEYWORDS = 'set|endset|if|elseif|else|endif|for|endfor|in|is|not|and|or|block|endblock|extends|include|embed|endembed|with|only|do|macro|endmacro|import|from|as|apply|endapply|verbatim|endverbatim|props|true|false|null|defined|empty|iterable|same';

    private const PHP_KEYWORDS = 'use|namespace|class|final|readonly|abstract|interface|trait|enum|extends|implements|public|private|protected|static|const|function|fn|return|new|if|else|elseif|foreach|for|as|while|match|throw|try|catch|finally|instanceof|array|string|int|float|bool|void|mixed|null|true|false|self|parent|echo|yield';

    public static function highlight(string $code, string $language): string
    {
        return match (strtolower($language)) {
            'twig', 'html', 'demo' => self::markup($code),
            'blade' => self::blade($code),
            'php' => self::php($code),
            'yaml', 'yml' => self::yaml($code),
            'bash', 'shell', 'sh', 'console' => self::shell($code),
            'css' => self::css($code),
            'json' => self::json($code),
            default => self::escape($code),
        };
    }

    /**
     * For an e-mail: the colors of the palette in style="", mail clients keep no class of a <style> on a <span>.
     */
    public static function inline(string $code, string $language, string $palette = 'light'): string
    {
        $colors = self::palette($palette);

        return (string) preg_replace_callback('/<span class="(t-[\w-]+)">/', static function (array $match) use ($colors): string {
            $style = isset($colors[$match[1]]) ? 'color: '.$colors[$match[1]].';' : '';
            $style .= match ($match[1]) {
                't-comment' => ' font-style: italic;',
                't-delim' => ' font-weight: bold;',
                default => '',
            };

            return '' !== $style ? '<span style="'.trim($style).'">' : '<span>';
        }, self::highlight($code, $language));
    }

    /**
     * @return array<string, string> background, color, border and the colors of the tokens
     */
    public static function palette(string $name): array
    {
        return self::PALETTES[$name] ?? throw new \InvalidArgumentException(\sprintf('No code palette "%s": "%s".', $name, implode('", "', array_keys(self::PALETTES))));
    }

    /** The tags as in Twig, the comments {{-- --}} and the directives: @foreach ($items as $item) */
    private static function blade(string $code): string
    {
        return self::markup($code, [
            ['t-comment', '\{\{--.*?--\}\}'],
            [static function (string $directive): string {
                $name = strcspn($directive, " (\n");

                return '<span class="t-kw">'.substr($directive, 0, $name).'</span>'.self::php(substr($directive, $name));
            }, '(?<![\w@.])@[a-z]\w*(?:\s*(\((?:[^()]++|(?-1))*\)))?'],
        ]);
    }

    /**
     * @param list<array{string|callable(string): string, string}> $first the rules before the ones of the markup
     */
    private static function markup(string $code, array $first = []): string
    {
        return self::tokenize($code, [
            ...$first,
            ['t-comment', '\{#.*?#\}|<!--.*?-->'],
            [self::twig(...), '\{\{.*?\}\}|\{%.*?%\}'],
            [static fn (string $tag): string => '<span class="t-punct">'.self::escape(substr($tag, 0, '/' === ($tag[1] ?? '') ? 2 : 1)).'</span><span class="t-tag">'.self::escape(ltrim($tag, '</')).'</span>', '<\/?[A-Za-z][\w:.-]*'],
            ['t-punct', '\/?>'],
            [self::dynamicProp(...), '(?<=\s):[A-Za-z_][\w.-]*="[^"]*"'],
            ['t-attr', '(?<=\s)[:@]?[A-Za-z_][\w:.-]*(?==)'],
            [static fn (string $string): string => self::stringWithTwig($string), '(?<==)"[^"]*"|(?<==)\'[^\']*\''],
        ]);
    }

    /** {{ ... }}, {% ... %} */
    private static function twig(string $code): string
    {
        $open = substr($code, 0, '-' === ($code[2] ?? '') ? 3 : 2);
        $close = substr($code, '-' === ($code[-3] ?? '') ? -3 : -2);
        $inner = substr($code, \strlen($open), -\strlen($close));

        return '<span class="t-delim">'.self::escape($open).'</span>'
            .self::expression($inner)
            .'<span class="t-delim">'.self::escape($close).'</span>';
    }

    /** A Twig expression: item.price|number_format(2), 'a' ~ b */
    private static function expression(string $code): string
    {
        return self::tokenize($code, [
            ['t-str', '"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\''],
            ['t-num', '\b\d+(?:\.\d+)?\b'],
            [static fn (string $filter): string => '<span class="t-punct">|</span>'.self::escape(substr($filter, 1, -\strlen(ltrim(substr($filter, 1))))).'<span class="t-fn">'.self::escape(ltrim(substr($filter, 1))).'</span>', '\|\s*\w+'],
            ['t-kw', '\b(?:'.self::TWIG_KEYWORDS.')\b'],
            ['t-fn', '\b[A-Za-z_]\w*(?=\()'],
            ['t-prop', '(?<=\.)[A-Za-z_]\w*'],
            ['t-var', '\b[A-Za-z_]\w*'],
        ]);
    }

    /** :title="'Hi ' ~ name": a prop of a component given as a Twig expression */
    private static function dynamicProp(string $prop): string
    {
        [$name, $value] = explode('=', $prop, 2);

        return '<span class="t-attr">'.self::escape($name).'</span>'
            .'<span class="t-punct">='.$value[0].'</span>'.self::expression(substr($value, 1, -1)).'<span class="t-punct">'.$value[0].'</span>';
    }

    /** "a {{ b }} c": an attribute value with Twig inside */
    private static function stringWithTwig(string $string): string
    {
        return self::tokenize($string, [[self::twig(...), '\{\{.*?\}\}|\{%.*?%\}']], 't-str');
    }

    private static function php(string $code): string
    {
        return self::tokenize($code, [
            ['t-comment', '\/\/[^\n]*|\/\*.*?\*\/|#(?!\[)[^\n]*'],
            ['t-kw', '<\?php'],
            ['t-str', '"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\''],
            ['t-attr-php', '#\[[A-Z]\w*'],
            ['t-var', '\$\w+'],
            ['t-num', '\b\d+(?:\.\d+)?\b'],
            ['t-kw', '\b(?:'.self::PHP_KEYWORDS.')\b'],
            ['t-type', '\\\\?\b[A-Z]\w*(?:\\\\[A-Z]\w*)*'],
            ['t-fn', '\b[a-z_]\w*(?=\()'],
            ['t-prop', '(?<=->)\w+|\b\w+(?=:\s)'],
        ]);
    }

    private static function yaml(string $code): string
    {
        return self::tokenize($code, [
            ['t-comment', '(?<![^\s])#[^\n]*'],
            ['t-attr', '(?<=^|\n)[ \t]*(?:-[ \t]+)?[\w.\-\/"\']+(?=:(?:\s|$))'],
            ['t-str', '"(?:[^"\\\\]|\\\\.)*"|\'[^\']*\'|%[\w.()-]+%'],
            ['t-kw', '\b(?:true|false|null|~)\b'],
            ['t-num', '(?<=:\s)-?\d+(?:\.\d+)?\b'],
            ['t-punct', '^[ \t]*-(?=\s)'],
        ]);
    }

    private static function shell(string $code): string
    {
        return self::tokenize($code, [
            ['t-comment', '(?<![^\s])#[^\n]*'],
            ['t-str', '"(?:[^"\\\\]|\\\\.)*"|\'[^\']*\''],
            ['t-punct', '(?<=^|\n)\$(?=\s)'],
            ['t-fn', '(?<=^|\n|\$ |&& |\| )[\w.\/-]+'],
            ['t-attr', '(?<=\s)--?[\w-]+'],
            ['t-var', '\$\w+'],
        ]);
    }

    private static function css(string $code): string
    {
        return self::tokenize($code, [
            ['t-comment', '\/\*.*?\*\/'],
            ['t-kw', '@[\w-]+'],
            ['t-str', '"[^"]*"|\'[^\']*\''],
            ['t-attr', '[\w-]+(?=\s*:[^{};]*;)'],
            ['t-num', '#[0-9a-fA-F]{3,8}\b|-?\d*\.?\d+(?:px|em|rem|%|s|ms|vh|vw)?\b'],
            ['t-tag', '[.#]?[A-Za-z_][\w-]*(?=[^{};]*\{)'],
        ]);
    }

    private static function json(string $code): string
    {
        return self::tokenize($code, [
            ['t-attr', '"(?:[^"\\\\]|\\\\.)*"(?=\s*:)'],
            ['t-str', '"(?:[^"\\\\]|\\\\.)*"'],
            ['t-kw', '\b(?:true|false|null)\b'],
            ['t-num', '-?\d+(?:\.\d+)?'],
        ]);
    }

    /**
     * @param list<array{string|\Closure(string): string, string}> $rules the first one that matches wins
     * @param string|null                                          $plain the class of the text between the tokens
     */
    private static function tokenize(string $code, array $rules, ?string $plain = null): string
    {
        $pattern = '/'.implode('|', array_map(static fn (int $index, array $rule): string => '(?<r'.$index.'>'.$rule[1].')', array_keys($rules), $rules)).'/s';

        $html = '';
        $offset = 0;
        $text = static fn (string $text): string => '' === $text || null === $plain ? self::escape($text) : '<span class="'.$plain.'">'.self::escape($text).'</span>';

        if (false === preg_match_all($pattern, $code, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL)) {
            return self::escape($code);
        }
        foreach ($matches as $match) {
            [$token, $position] = $match[0];
            if ('' === $token) {
                continue;
            }
            $html .= $text(substr($code, $offset, $position - $offset));
            foreach ($rules as $index => [$render]) {
                if (null !== ($match['r'.$index][0] ?? null)) {
                    $html .= \is_string($render) ? '<span class="'.$render.'">'.self::escape($token).'</span>' : $render($token);

                    break;
                }
            }
            $offset = $position + \strlen($token);
        }

        return $html.$text(substr($code, $offset));
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }
}
