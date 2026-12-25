<?php

namespace Typefoundry\Letterpress\Syntax;

use Typefoundry\Letterpress\TemplateSyntax;

/**
 * What an e-mail asks of the substitutions of each recipient, read from its constructions:
 * - printed: the names put in the e-mail as they are, outside a loop and with no default or condition on them;
 *   a recipient without one gets an empty place (Velocity: "$name" itself);
 * - mentioned: every name the e-mail reads, the conditions and the lists of the loops too;
 * - problems: the blocks not closed or closed by another one ({{#if}} without {{/if}}, *|IF:|* without *|END:IF|*).
 *
 * Only the first part of a path is a name of the substitutions: order.number is "order". The names of the mail service
 * itself (UnsubscribeUrl, *|UNSUB|*, pm:unsubscribe) are not taken. It is a reading of the
 * constructions, not the template engine: a name built at run time is not seen.
 */
final readonly class SubstitutionAnalysis
{
    private const SYSTEM = [
        'UnsubscribeUrl', '_ReadTrackUrl', '_RecipientAddress', 'unsubscribe', 'unsubscribe_url', 'amazonSESUnsubscribeUrl',
    ];
    private const MAILCHIMP_SYSTEM = [
        'UNSUB', 'UPDATE_PROFILE', 'ARCHIVE', 'ARCHIVE_PAGE', 'FORWARD', 'EMAIL', 'DATE', 'CURRENT_YEAR', 'LIST_ADDRESS',
        'LIST_ADDRESS_HTML', 'LIST_ADDRESSLINE_TEXT', 'LIST_DESCRIPTION', 'LIST_NAME', 'LIST_COMPANY', 'ABOUT_LIST',
        'REWARDS', 'REWARDS_TEXT', 'MC_PREVIEW_TEXT', 'MC_SUBJECT', 'MC_LANGUAGE', 'UNIQID',
    ];
    private const LIQUID_BLOCKS = ['if', 'unless', 'case', 'for', 'capture', 'tablerow'];
    private const LIQUID_KEYWORDS = ['and', 'or', 'not', 'contains', 'in', 'true', 'false', 'nil', 'null', 'empty', 'blank', 'limit', 'offset', 'reversed', 'forloop', 'tablerowloop', 'with', 'as'];
    private const HANDLEBARS_HELPERS = ['if', 'unless', 'each', 'with', 'lookup', 'log', 'else', 'equals', 'equal', 'notEquals', 'greaterThan', 'lessThan', 'and', 'or', 'length', 'insert', 'formatDate'];
    /** The blocks of Handlebars whose content reads the names of an item, not of the recipient */
    private const HANDLEBARS_CONTEXT_BLOCKS = ['each', 'with'];

    /**
     * @param list<string> $printed
     * @param list<string> $mentioned
     * @param list<string> $problems
     */
    private function __construct(
        public array $printed,
        public array $mentioned,
        public array $problems,
    ) {
    }

    public static function of(string $source, TemplateSyntax $syntax): self
    {
        $state = new SubstitutionCollector();

        if (TemplateSyntax::NONE !== $syntax) {
            $tokens = array_map(
                static fn (SyntaxSpan $span): string => substr($source, $span->offset, $span->length),
                SyntaxGuard::finder($syntax)->find($source),
            );
            match ($syntax) {
                TemplateSyntax::SIMPLE => self::simple($source, $tokens, $state),
                TemplateSyntax::LIQUID => self::liquid($tokens, $state),
                TemplateSyntax::VELOCITY => self::velocity($tokens, $state),
                TemplateSyntax::HANDLEBARS, TemplateSyntax::MUSTACHE => self::mustache($tokens, TemplateSyntax::HANDLEBARS === $syntax, $state),
                TemplateSyntax::MAILCHIMP => self::mailchimp($tokens, $state),
            };
        }

        $system = array_flip(self::SYSTEM);
        $keep = static fn (array $names): array => array_values(array_filter(array_map('strval', array_keys($names)), static fn (string $name): bool => !isset($system[$name])));

        return new self(
            $keep(array_diff_key($state->printed, $state->guarded)),
            $keep($state->mentioned),
            array_values(array_unique($state->problems)),
        );
    }

    /**
     * @param list<string> $tokens
     */
    private static function simple(string $source, array $tokens, SubstitutionCollector $state): void
    {
        foreach ($tokens as $token) {
            preg_match_all('/\{\{(\w+)(\|)?/', $token, $matches, \PREG_SET_ORDER);
            foreach ($matches as $index => $match) {
                0 === $index && !isset($match[2]) ? $state->print($match[1]) : $state->mention($match[1], 0 === $index);
            }
        }
        if (substr_count($source, '{{') > array_sum(array_map(static fn (string $token): int => substr_count($token, '{{'), $tokens))) {
            $state->problems[] = 'A "{{" is not closed by "}}"';
        }
    }

    /**
     * @param list<string> $tokens
     */
    private static function liquid(array $tokens, SubstitutionCollector $state): void
    {
        $locals = ['forloop' => true, 'tablerowloop' => true];
        $stack = [];
        foreach ($tokens as $token) {
            if (str_starts_with($token, '{{')) {
                $expression = trim(substr($token, 2, -2), " -\t\n\r");
                $name = self::liquidRoot($expression);
                if (null !== $name && !isset($locals[$name])) {
                    1 === preg_match('/\|\s*default\b/', $expression) ? $state->mention($name, true) : $state->print($name);
                }
                continue;
            }
            if (1 !== preg_match('/^\{%-?\s*(\w+)(.*?)-?%\}$/s', $token, $m)) {
                continue;
            }
            [, $tag, $arguments] = $m;
            if ('raw' === $tag || 'comment' === $tag) {
                continue;
            }
            if (\in_array($tag, ['for', 'tablerow'], true) && 1 === preg_match('/^\s*(\w+)\s+in\s+(.*)$/s', $arguments, $loop)) {
                $locals[$loop[1]] = true;
                $arguments = $loop[2];
            } elseif (\in_array($tag, ['assign', 'capture', 'increment', 'decrement'], true) && 1 === preg_match('/^\s*(\w+)/', $arguments, $variable)) {
                $locals[$variable[1]] = true;
                $arguments = 'assign' === $tag ? (string) substr($arguments, (int) strpos($arguments, '=') + 1) : '';
            }
            foreach (self::liquidNames($arguments) as $name) {
                if (!isset($locals[$name])) {
                    $state->mention($name, \in_array($tag, ['if', 'unless', 'elsif', 'case', 'when'], true));
                }
            }

            if (\in_array($tag, self::LIQUID_BLOCKS, true)) {
                $stack[] = $tag;
            } elseif (str_starts_with($tag, 'end') && \in_array(substr($tag, 3), self::LIQUID_BLOCKS, true)) {
                $open = array_pop($stack);
                if ($open !== substr($tag, 3)) {
                    $state->problems[] = null === $open ? \sprintf('{%% %s %%} closes no block', $tag) : \sprintf('{%% %s %%} closes {%% %s %%}', $tag, $open);
                }
            }
        }
        foreach ($stack as $open) {
            $state->problems[] = \sprintf('{%% %1$s %%} is not closed by {%% end%1$s %%}', $open);
        }
    }

    private static function liquidRoot(string $expression): ?string
    {
        $names = self::liquidNames((string) preg_replace('/\|.*$/s', '', $expression));

        return $names[0] ?? null;
    }

    /**
     * @return list<string> the roots of the paths, without the strings, the numbers and the keywords
     */
    private static function liquidNames(string $expression): array
    {
        $expression = (string) preg_replace('/"[^"]*"|\'[^\']*\'/', '', $expression);
        // The filters are not names: | upcase, | default: x keeps x
        $expression = (string) preg_replace('/\|\s*\w+/', '|', $expression);
        preg_match_all('/(?<![\w.])([a-zA-Z_]\w*)/', $expression, $matches);

        return array_values(array_diff(array_unique($matches[1]), self::LIQUID_KEYWORDS));
    }

    /**
     * @param list<string> $tokens
     */
    private static function velocity(array $tokens, SubstitutionCollector $state): void
    {
        $locals = ['velocityCount' => true, 'foreach' => true, 'velocityHasNext' => true];
        $depth = 0;
        foreach ($tokens as $token) {
            if (str_starts_with($token, '$')) {
                if (1 === preg_match('/^\$!?\{?([a-zA-Z]\w*)/', $token, $m) && !isset($locals[$m[1]])) {
                    $state->print($m[1]);
                }
                continue;
            }
            if (1 !== preg_match('/^#\{?([a-z]+)\}?\s*(?:\((.*)\))?$/s', $token, $m)) {
                continue;
            }
            $directive = $m[1];
            $arguments = $m[2] ?? '';
            if ('foreach' === $directive && 1 === preg_match('/^\s*\$(\w+)\s+in\s+(.*)$/s', $arguments, $loop)) {
                $locals[$loop[1]] = true;
                $arguments = $loop[2];
            } elseif ('set' === $directive && 1 === preg_match('/^\s*\$(\w+)\s*=(.*)$/s', $arguments, $set)) {
                $locals[$set[1]] = true;
                $arguments = $set[2];
            } elseif ('macro' === $directive) {
                preg_match_all('/\$(\w+)/', $arguments, $parameters);
                $locals += array_fill_keys($parameters[1], true);
                $arguments = '';
            }
            preg_match_all('/\$!?\{?([a-zA-Z]\w*)/', $arguments, $names);
            foreach ($names[1] as $name) {
                if (!isset($locals[$name])) {
                    $state->mention($name, \in_array($directive, ['if', 'elseif'], true));
                }
            }

            if (\in_array($directive, ['if', 'foreach', 'macro', 'define'], true)) {
                ++$depth;
            } elseif ('end' === $directive && --$depth < 0) {
                $state->problems[] = 'A #end closes no #if or #foreach';
                $depth = 0;
            }
        }
        if ($depth > 0) {
            $state->problems[] = \sprintf('%d #if or #foreach not closed by #end', $depth);
        }
    }

    /**
     * Handlebars and Mustache: {{#x}} {{^x}} {{/x}}; Handlebars has helpers ({{#if x}}, {{#each items}}),
     * a section of Mustache over a name reads the names of its value inside.
     *
     * @param list<string> $tokens
     */
    private static function mustache(array $tokens, bool $handlebars, SubstitutionCollector $state): void
    {
        /** @var list<array{string, bool}> $stack the name of a block, whether its content reads the names of an item */
        $stack = [];
        foreach ($tokens as $token) {
            $inner = trim((string) preg_replace('/^\{\{\{?~?|~?\}?\}\}$/', '', $token));
            if ('' === $inner || '!' === $inner[0] || '>' === $inner[0] || 1 === preg_match('/^else\b/', $inner)) {
                continue;
            }
            $inItem = [] !== array_filter($stack, static fn (array $block): bool => $block[1]);
            $kind = $inner[0];

            if ('#' === $kind || '^' === $kind) {
                $words = self::words(substr($inner, 1));
                $block = $words[0] ?? '';
                $helper = $handlebars && \in_array($block, self::HANDLEBARS_HELPERS, true);
                $names = $helper ? \array_slice($words, 1) : [$block];
                foreach ($names as $name) {
                    if (null !== ($root = self::mustacheRoot($name)) && (!$inItem || str_starts_with($name, '../'))) {
                        $state->mention($root, true);
                    }
                }
                // {{#each items}}, {{#with x}}, a section of Mustache: the content reads the names of the item;
                // {{^x}} and {{#if x}} keep the names of the recipient
                $stack[] = [$block, '#' === $kind && ($helper ? \in_array($block, self::HANDLEBARS_CONTEXT_BLOCKS, true) : true)];
                continue;
            }
            if ('/' === $kind) {
                $closed = trim(substr($inner, 1));
                $open = array_pop($stack);
                if (null === $open) {
                    $state->problems[] = \sprintf('{{/%s}} closes no block', $closed);
                } elseif ($open[0] !== $closed) {
                    $state->problems[] = \sprintf('{{/%s}} closes {{#%s}}', $closed, $open[0]);
                }
                continue;
            }

            $words = self::words(ltrim($inner, '&{ '));
            $helper = $handlebars && \count($words) > 1;
            foreach ($helper ? \array_slice($words, 1) : \array_slice($words, 0, 1) as $name) {
                if (null === ($root = self::mustacheRoot($name))) {
                    continue;
                }
                // In a loop only {{../name}} is of the recipient; it is printed for each item, the loop may be empty
                if ($inItem) {
                    if (str_starts_with($name, '../')) {
                        $state->mention($root);
                    }
                    continue;
                }
                // {{insert name "default=…"}}: a default; other helpers read their arguments
                $helper ? $state->mention($root, 'insert' === $words[0]) : $state->print($root);
            }
        }
        foreach ($stack as [$open]) {
            $state->problems[] = \sprintf('{{#%1$s}} is not closed by {{/%1$s}}', $open);
        }
    }

    /**
     * @return list<string> the words of a tag, the strings as one word
     */
    private static function words(string $text): array
    {
        preg_match_all('/"[^"]*"|\'[^\']*\'|[^\s]+/', trim($text), $matches);

        return $matches[0];
    }

    private static function mustacheRoot(string $path): ?string
    {
        // this, ., @index, ../parent, "a string", 5, key=value of a helper, pm:unsubscribe of Postmark
        if (1 !== preg_match('/^(?:\.\.\/)*([a-zA-Z_][\w-]*)(?:[.\/]|$)/', $path, $m) || \in_array($m[1], ['this', 'true', 'false', 'null', 'undefined'], true) || str_contains($path, '=') || str_contains($path, ':')) {
            return null;
        }

        return $m[1];
    }

    /**
     * @param list<string> $tokens
     */
    private static function mailchimp(array $tokens, SubstitutionCollector $state): void
    {
        $system = array_flip(self::MAILCHIMP_SYSTEM);
        $stack = [];
        foreach ($tokens as $token) {
            $tag = trim(substr($token, 2, -2));
            if (1 === preg_match('/^(IF|IFNOT|ELSEIF):\s*(\w+)/', $tag, $m)) {
                $state->mention($m[2], true);
                if ('ELSEIF' !== $m[1]) {
                    $stack[] = 'IF';
                }
            } elseif (str_starts_with($tag, 'INTERESTED:')) {
                $stack[] = 'INTERESTED';
            } elseif (1 === preg_match('/^END:(IF|INTERESTED)$/', $tag, $m)) {
                $open = array_pop($stack);
                if ($open !== $m[1]) {
                    $state->problems[] = null === $open ? \sprintf('*|%s|* closes no block', $tag) : \sprintf('*|%s|* closes *|%s:|*', $tag, $open);
                }
            } elseif (!str_contains($tag, ':') && !isset($system[strtoupper($tag)]) && 1 === preg_match('/^\w+$/', $tag)) {
                $state->print($tag);
            }
        }
        foreach ($stack as $open) {
            $state->problems[] = \sprintf('*|%s:|* is not closed by *|END:%s|*', $open, $open);
        }
    }
}
