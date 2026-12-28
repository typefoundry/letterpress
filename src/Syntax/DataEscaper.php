<?php

namespace Typefoundry\Letterpress\Syntax;

use Typefoundry\Letterpress\TemplateSyntax;

/**
 * Keeps the data of an e-mail from becoming substitutions of the mail service.
 *
 * "{{x}}" in the name of a customer would be a substitution of an e-mail sent with "simple", "liquid", "handlebars" or
 * "mustache", "$x" and "#if" with "velocity", "*|X|*" with "mailchimp". So while
 * EmailRenderer renders, the output of Twig ({{ name }}, the props of components) is escaped with the "email_html"
 * strategy: HTML, and the characters that start a construction of the template engine of the e-mail ("{", "$", "#",
 * "*") become markers.
 *
 * The template itself is trusted: [[Name]], the static attributes of <…> (trust()) and the text of the
 * template are not escaped.
 *
 * The markers are characters of the Unicode Private Use Area: they go through the DOM of the CSS inliner as they
 * are, an HTML entity would become the character again. At the end they become entities in the HTML (&#123;, %7B in
 * a URL) and the character with a zero width space after it in the text version, where entities are not decoded.
 */
final class DataEscaper
{
    /** Twig escaping strategy of the e-mail environment */
    public const STRATEGY = 'email_html';

    private const MARKERS = ['{' => "\u{E07B}", '$' => "\u{E024}", '#' => "\u{E023}", '*' => "\u{E02A}"];

    /** Characters that start a construction of a template engine */
    private const SIGNIFICANT = [
        'simple' => ['{'],
        'liquid' => ['{'],
        'velocity' => ['$', '#'],
        'handlebars' => ['{'],
        'mustache' => ['{'],
        'mailchimp' => ['*'],
    ];

    private const ZERO_WIDTH_SPACE = "\u{200B}";

    /** @var list<TemplateSyntax> the render in progress last, EmailRenderer renders inside a render too */
    private array $syntaxes = [];

    /** @var array<string, true> strings of the template rendered now */
    private array $trusted = [];

    public function begin(TemplateSyntax $syntax): void
    {
        if ([] === $this->syntaxes) {
            $this->trusted = [];
        }
        $this->syntaxes[] = $syntax;
    }

    public function end(): void
    {
        array_pop($this->syntaxes);
        if ([] === $this->syntaxes) {
            $this->trusted = [];
        }
    }

    /**
     * The template engine of the e-mail being rendered.
     */
    public function syntax(): ?TemplateSyntax
    {
        return end($this->syntaxes) ?: null;
    }

    /**
     * A string written in the template: it is not escaped when printed.
     */
    public function trust(string $text): string
    {
        if ([] !== $this->syntaxes) {
            $this->trusted[$text] = true;
        }

        return $text;
    }

    /**
     * A string of the template and data joined: href="https://a.test/{{ id }}?n=[[Name]]".
     * The data parts are neutralized, the result is trusted.
     */
    public function concat(mixed ...$parts): string
    {
        $text = '';
        foreach ($parts as $part) {
            $text .= $this->neutralize(self::toString($part));
        }

        return $this->trust($text);
    }

    /**
     * The constructions of the template engine of the rendered e-mail in the data → markers.
     * Nothing outside EmailRenderer::render() and for "none".
     */
    public function neutralize(string $text): string
    {
        $syntax = end($this->syntaxes);
        if (false === $syntax || '' === $text || isset($this->trusted[$text])) {
            return $text;
        }

        $characters = self::SIGNIFICANT[$syntax->value] ?? [];
        if ([] === $characters) {
            return $text;
        }

        return strtr($text, array_intersect_key(self::MARKERS, array_flip($characters)));
    }

    /**
     * The "email_html" escaping strategy of Twig.
     */
    public function escapeHtml(mixed $value, ?string $charset = null): mixed
    {
        if (!\is_string($value)) {
            if (!\is_scalar($value) && null !== $value) {
                return $value;
            }
            $value = self::toString($value);
        }

        return htmlspecialchars($this->neutralize($value), \ENT_QUOTES | \ENT_SUBSTITUTE, $charset ?: 'UTF-8');
    }

    /**
     * The data in the HTML a filter or a function made (|nl2br, |e, one of the application): escaped already, so the
     * constructions of the template engine alone. The # of an entity (&#039;) stays.
     */
    public function neutralizeHtml(mixed $html): string
    {
        $html = self::toString($html);

        return implode('', array_map(
            fn (string $part): string => 1 === preg_match('/^&#\w+;$/', $part) ? $part : $this->neutralize($part),
            preg_split('/(&#\w+;)/', $html, -1, \PREG_SPLIT_DELIM_CAPTURE) ?: [$html],
        ));
    }

    /**
     * The markers of a built HTML → HTML entities; in URLs the DOM has percent-encoded them → %7B, %24, %23.
     */
    public static function markersToHtml(string $html): string
    {
        $replacements = [];
        foreach (self::MARKERS as $character => $marker) {
            $replacements[$marker] = '&#'.\ord($character).';';
            $percentEncoded = strtoupper(implode('', array_map(
                static fn (string $byte): string => '%'.bin2hex($byte),
                str_split($marker),
            )));
            $replacements[$percentEncoded] = '%'.strtoupper(bin2hex($character));
            $replacements[strtolower($percentEncoded)] = '%'.strtoupper(bin2hex($character));
        }

        return strtr($html, $replacements);
    }

    /**
     * The markers of a text version → the character and a zero width space: "{{x}}" is not a substitution.
     */
    public static function markersToText(string $text): string
    {
        $replacements = [];
        foreach (self::MARKERS as $character => $marker) {
            $replacements[$marker] = $character.self::ZERO_WIDTH_SPACE;
        }

        return strtr($text, $replacements);
    }

    /**
     * A text known to be safe for the template engine, written as markers: the default of <Substitution>.
     *
     * @param list<string> $characters
     */
    public static function mark(string $text, array $characters): string
    {
        return strtr($text, array_intersect_key(self::MARKERS, array_flip($characters)));
    }

    private static function toString(mixed $value): string
    {
        return match (true) {
            null === $value, false === $value => '',
            true === $value => '1',
            default => (string) $value,
        };
    }
}
