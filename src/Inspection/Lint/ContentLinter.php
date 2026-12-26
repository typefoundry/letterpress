<?php

namespace Typefoundry\Letterpress\Inspection\Lint;

use Typefoundry\Letterpress\Syntax\SubstitutionAnalysis;
use Typefoundry\Letterpress\Syntax\SyntaxGuard;
use Typefoundry\Letterpress\TemplateSyntax;

/**
 * Checks what the built HTML does not hold, the class of the e-mail does:
 * - the subject: empty, longer than a phone shows, a substitution of an e-mail without a template engine;
 * - the substitutions of the e-mail and of previewSubstitutions(): a name the e-mail prints without a value,
 *   a value the e-mail does not use (a typo of the name);
 * - a theme without the dark mode, the texts hard to read in it (DarkModeLinter).
 */
final class ContentLinter
{
    /** A phone shows about so many characters of the subject in the list of the e-mails */
    public const SUBJECT_LENGTH = 60;

    /** What a substitution takes in the subject when it is counted: a name, a number */
    private const SUBSTITUTION_LENGTH = 6;

    /**
     * @param array<string, mixed>|null $substitutions previewSubstitutions(); null: the e-mail has none
     * @param bool|null                 $darkMode      whether the theme has dark_colors; null: not known
     *
     * @return list<EmailWarning>
     */
    public function lint(string $html, TemplateSyntax $syntax, ?string $subject = null, ?array $substitutions = null, ?bool $darkMode = null): array
    {
        $warnings = [];

        if (null !== $subject) {
            array_push($warnings, ...$this->subject($subject, $syntax));
        }
        if (null !== $substitutions && [] !== $substitutions && TemplateSyntax::NONE !== $syntax) {
            array_push($warnings, ...$this->substitutions(($subject ?? '')."\n".$html, $syntax, $substitutions));
        }
        if (false === $darkMode) {
            $warnings[] = new EmailWarning(
                EmailWarning::INFO,
                'The theme has no dark mode: Apple Mail and iOS show the e-mail light in their dark mode, Outlook and Gmail repaint it by themselves',
                'Give the CSS of the theme its dark colors: @media (prefers-color-scheme: dark) { @theme { --color-surface: #18181b; } }.',
            );
        } else {
            array_push($warnings, ...(new DarkModeLinter())->lint($html));
        }

        return $warnings;
    }

    /**
     * @return list<EmailWarning>
     */
    private function subject(string $subject, TemplateSyntax $syntax): array
    {
        if ('' === trim($subject)) {
            return [new EmailWarning(EmailWarning::WARNING, 'The subject is empty: mail clients show "(no subject)", spam filters do not like it', 'Return the subject from getSubject().')];
        }

        $warnings = [];
        if (TemplateSyntax::NONE === $syntax) {
            if (1 === preg_match('/\{\{\s*[#\/^]?[A-Za-z_][\w.]*\s*(?:\|[^{}]*)?\}\}|\*\|[A-Z_]+\|\*/', $subject, $match)) {
                $warnings[] = new EmailWarning(EmailWarning::WARNING, 'A substitution in the subject of an e-mail without a template engine: the recipient sees it as it is', \sprintf('Give the template engine of the mail service: <Html syntax="...">. Found: %s', $match[0]));
            }
        } else {
            foreach (SubstitutionAnalysis::of($subject, $syntax)->problems as $problem) {
                $warnings[] = new EmailWarning(EmailWarning::ERROR, \sprintf('In the subject, %s', lcfirst($problem)), 'Close the block in the subject too.');
            }
        }

        $length = self::visibleLength($subject, $syntax);
        if (null !== $length && $length > self::SUBJECT_LENGTH) {
            $warnings[] = new EmailWarning(
                EmailWarning::INFO,
                \sprintf('The subject is about %d characters: a phone shows about %d, the end is cut', $length, self::SUBJECT_LENGTH),
                'Put what matters at the beginning; the preview text goes on after it.',
            );
        }

        return $warnings;
    }

    /**
     * The characters of the subject the recipient sees, a variable as a short word; null for a subject with conditions:
     * the recipient sees one of its branches, which one is not known here.
     */
    private static function visibleLength(string $subject, TemplateSyntax $syntax): ?int
    {
        if (TemplateSyntax::NONE === $syntax) {
            return mb_strlen($subject);
        }

        $length = mb_strlen($subject);
        foreach (SyntaxGuard::finder($syntax)->find($subject) as $span) {
            if ($span->isDirective) {
                return null;
            }
            $length += self::SUBSTITUTION_LENGTH - mb_strlen(substr($subject, $span->offset, $span->length));
        }

        return max(0, $length);
    }

    /**
     * @param array<string, mixed> $substitutions
     *
     * @return list<EmailWarning>
     */
    private function substitutions(string $source, TemplateSyntax $syntax, array $substitutions): array
    {
        $analysis = SubstitutionAnalysis::of($source, $syntax);
        // Mailchimp takes the merge tags in any case
        $key = TemplateSyntax::MAILCHIMP === $syntax ? strtoupper(...) : static fn (string $name): string => $name;
        $given = [];
        foreach (array_keys($substitutions) as $name) {
            $given[$key((string) $name)] = (string) $name;
        }
        $mentioned = array_flip(array_map($key, $analysis->mentioned));

        $warnings = [];
        $missing = array_values(array_filter($analysis->printed, static fn (string $name): bool => !isset($given[$key($name)])));
        if ([] !== $missing) {
            $warnings[] = new EmailWarning(
                EmailWarning::WARNING,
                \sprintf('Not in previewSubstitutions(): %s', implode(', ', $missing)),
                TemplateSyntax::VELOCITY === $syntax
                    ? 'A recipient without it gets "$name" itself in the e-mail; give it to every recipient, write $!name or a default (<Substitution default="...">).'
                    : 'A recipient without it gets an empty place; give it to every recipient, or a default (<Substitution default="...">). A typo of the name is found so too.',
            );
        }
        $unused = array_values(array_filter($given, static fn (string $name, string $normalized): bool => !isset($mentioned[$normalized]), \ARRAY_FILTER_USE_BOTH));
        if ([] !== $unused) {
            $warnings[] = new EmailWarning(
                EmailWarning::INFO,
                \sprintf('previewSubstitutions() has values the e-mail does not use: %s', implode(', ', $unused)),
                'A typo of the name in the template, or a value left from an old version of it.',
            );
        }

        return $warnings;
    }
}
