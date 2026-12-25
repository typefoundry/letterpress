<?php

namespace Typefoundry\Letterpress\Syntax;

use Typefoundry\Letterpress\TemplateSyntax;

/**
 * A substitution of the mail service in the syntax of the template engine the e-mail is built for:
 * one template works with any of them (<Substitution>, <a href="{{ email_unsubscribe_url() }}">).
 */
final class SubstitutionWriter
{
    /** Names of substitutions of the simple engine, as the API of the mail service checks them */
    private const SIMPLE_NAME_PATTERN = '/^[a-zA-Z]\w*$/';
    /** Liquid, Velocity, Handlebars and Mustache take a path: order.number */
    private const PATH_PATTERN = '/^[a-zA-Z_]\w*(?:\.[a-zA-Z_]\w*)*$/';
    /** A merge tag of Mailchimp: FNAME, ORDER_ID; Mandrill takes lower case too */
    private const MERGE_TAG_PATTERN = '/^[a-zA-Z0-9_]+$/';

    /**
     * {{Name|default}}, {{ Name | default: "default" }}, #if($Name)${Name}#{else}default#end,
     * {{#if Name}}{{Name}}{{else}}default{{/if}}, {{#Name}}{{.}}{{/Name}}{{^Name}}default{{/Name}};
     * *|NAME|* without the default: Mailchimp has none, a recipient without the value gets the default of the audience
     * field or an empty place; the default itself for "none".
     *
     * @return string HTML: the default is escaped
     *
     * @throws \InvalidArgumentException the name or the default cannot be written in the syntax
     */
    public static function write(TemplateSyntax $syntax, string $name, string $default = ''): string
    {
        if (TemplateSyntax::NONE === $syntax) {
            return self::escape($default);
        }

        $pattern = match ($syntax) {
            TemplateSyntax::SIMPLE => self::SIMPLE_NAME_PATTERN,
            TemplateSyntax::MAILCHIMP => self::MERGE_TAG_PATTERN,
            default => self::PATH_PATTERN,
        };
        if (1 !== preg_match($pattern, $name)) {
            throw new \InvalidArgumentException(\sprintf('Substitution name "%s" is not valid for the "%s" template engine', $name, $syntax->value));
        }

        return match ($syntax) {
            TemplateSyntax::SIMPLE => self::simple($name, $default),
            TemplateSyntax::LIQUID => self::liquid($name, $default),
            TemplateSyntax::VELOCITY => '' === $default
                ? '$!{'.$name.'}'
                : \sprintf('#if($%1$s)${%1$s}#{else}%2$s#end', $name, self::velocityText($default)),
            TemplateSyntax::HANDLEBARS => '' === $default
                ? '{{'.$name.'}}'
                : \sprintf('{{#if %1$s}}{{%1$s}}{{else}}%2$s{{/if}}', $name, self::curlyText($default, 'Handlebars')),
            // {{.}}: the value of the section itself, Mustachio of Postmark does not look a name up in the outer context
            TemplateSyntax::MUSTACHE => '' === $default
                ? '{{'.$name.'}}'
                : \sprintf('{{#%1$s}}{{.}}{{/%1$s}}{{^%1$s}}%2$s{{/%1$s}}', $name, self::curlyText($default, 'Mustache')),
            TemplateSyntax::MAILCHIMP => '*|'.$name.'|*',
        };
    }

    /**
     * The address the mail service puts the unsubscribe link of the recipient in. Without it in the HTML Unisender Go adds
     * its own unsubscribe block at the end of the e-mail. "none" takes the Velocity form, as Unisender Go does.
     * Handlebars: the one of Amazon SES (the list management of its API v2); Mustache: the one of Postmark; Mailchimp:
     * *|UNSUB|*.
     */
    public static function unsubscribeUrl(TemplateSyntax $syntax): string
    {
        return match ($syntax) {
            TemplateSyntax::SIMPLE, TemplateSyntax::LIQUID => '{{UnsubscribeUrl}}',
            TemplateSyntax::VELOCITY, TemplateSyntax::NONE => '${UnsubscribeUrl}',
            TemplateSyntax::HANDLEBARS => '{{amazonSESUnsubscribeUrl}}',
            TemplateSyntax::MUSTACHE => '{{{ pm:unsubscribe }}}',
            TemplateSyntax::MAILCHIMP => '*|UNSUB|*',
        };
    }

    private static function simple(string $name, string $default): string
    {
        if ('' === $default) {
            return '{{'.$name.'}}';
        }
        if (str_contains($default, '{{') || str_contains($default, '}}')) {
            throw new \InvalidArgumentException('A default of a simple substitution cannot contain "{{" or "}}"');
        }

        return '{{'.$name.'|'.self::escape($default).'}}';
    }

    private static function liquid(string $name, string $default): string
    {
        if ('' === $default) {
            return '{{ '.$name.' }}';
        }
        if (str_contains($default, '{{') || str_contains($default, '}}')) {
            throw new \InvalidArgumentException('A default of a Liquid substitution cannot contain "{{" or "}}"');
        }

        // Liquid strings have no escapes: the quote that is not in the text
        $quote = str_contains($default, '"') ? "'" : '"';
        if (str_contains($default, $quote)) {
            throw new \InvalidArgumentException('A default of a Liquid substitution cannot contain both quotes');
        }

        return \sprintf('{{ %s | default: %s%s%s }}', $name, $quote, self::escape($default), $quote);
    }

    /**
     * The default of Handlebars and Mustache: the text of the section, "{{" would start a tag.
     */
    private static function curlyText(string $default, string $engine): string
    {
        if (str_contains($default, '{{')) {
            throw new \InvalidArgumentException(\sprintf('A default of a %s substitution cannot contain "{{"', $engine));
        }

        return self::escape($default);
    }

    /**
     * Text of Velocity: "$" and "#" would start a reference or a directive. Markers, so they become entities in
     * the HTML and are broken by a zero width space in the text version (DataEscaper).
     */
    private static function velocityText(string $text): string
    {
        return DataEscaper::mark(self::escape($text), ['$', '#']);
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }
}
