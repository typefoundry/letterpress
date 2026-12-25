<?php

namespace Typefoundry\Letterpress\Infrastructure\Testing;

use PHPUnit\Framework\Assert;
use Typefoundry\Letterpress\Inspection\Lint\EmailWarning;
use Typefoundry\Letterpress\RenderedEmail;

/**
 * Assertions of PHPUnit for a built e-mail:
 *
 *     use EmailAssertions;
 *
 *     $email = $renderer->renderHtmlAndText(new OrderEmail(...));
 *
 *     self::assertEmailHasNoErrors($email);
 *     self::assertEmailContainsText($email, 'Thank you, Ann!');
 *     self::assertEmailHasLink($email, 'https://example.com/track/10234', 'Track the parcel');
 *     self::assertEmailHasSubstitution($email, 'Name');
 *     self::assertEmailHasUnsubscribeLink($email);
 *     self::assertEmailMatchesSnapshot($email, __DIR__ . '/snapshots/order.html');
 */
trait EmailAssertions
{
    /**
     * No error: Gmail does not clip it, images and links have absolute URLs...
     */
    public static function assertEmailHasNoErrors(RenderedEmail $email): void
    {
        Assert::assertSame([], self::describeWarnings($email->errors()), 'The e-mail has errors');
    }

    /**
     * No error and no warning; the info ones are allowed.
     */
    public static function assertEmailHasNoWarnings(RenderedEmail $email): void
    {
        $warnings = array_values(array_filter(
            $email->warnings,
            static fn (EmailWarning $warning): bool => EmailWarning::INFO !== $warning->level,
        ));

        Assert::assertSame([], self::describeWarnings($warnings), 'The e-mail has warnings');
    }

    /**
     * A warning or an error with this text in its message.
     */
    public static function assertEmailHasWarning(RenderedEmail $email, string $message): void
    {
        foreach ($email->warnings as $warning) {
            if (str_contains($warning->message, $message)) {
                Assert::assertStringContainsString($message, $warning->message);

                return;
            }
        }

        Assert::fail(\sprintf(
            "No warning with \"%s\", the warnings:\n%s",
            $message,
            implode("\n", self::describeWarnings($email->warnings)) ?: '(none)',
        ));
    }

    /**
     * The text is in the text version: what the recipient reads, without the tags.
     */
    public static function assertEmailContainsText(RenderedEmail $email, string $text): void
    {
        Assert::assertStringContainsString($text, self::normalizeSpaces($email->text), 'The text version has no such text');
    }

    public static function assertEmailNotContainsText(RenderedEmail $email, string $text): void
    {
        Assert::assertStringNotContainsString($text, self::normalizeSpaces($email->text));
    }

    public static function assertEmailHtmlContains(RenderedEmail $email, string $html): void
    {
        Assert::assertStringContainsString($html, $email->html);
    }

    /**
     * A link to the URL; with its text when given.
     */
    public static function assertEmailHasLink(RenderedEmail $email, string $url, ?string $text = null): void
    {
        preg_match_all('#<a\b[^>]*\shref="([^"]*)"[^>]*>(.*?)</a>#is', $email->html, $links, \PREG_SET_ORDER);

        $found = [];
        foreach ($links as [, $href, $content]) {
            $href = html_entity_decode($href, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
            $content = self::normalizeSpaces(html_entity_decode(strip_tags($content), \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
            if ($href === $url && (null === $text || $content === $text)) {
                Assert::assertSame($url, $href);

                return;
            }
            $found[] = \sprintf('"%s" → %s', $content, $href);
        }

        Assert::fail(\sprintf(
            "No link to %s%s, the links:\n%s",
            $url,
            null !== $text ? \sprintf(' with the text "%s"', $text) : '',
            implode("\n", $found) ?: '(none)',
        ));
    }

    /**
     * A substitution of the mail service by its name, in the syntax of the e-mail: {{Name}}, {{ Name | ... }}, $Name, ${Name}.
     */
    public static function assertEmailHasSubstitution(RenderedEmail $email, string $name): void
    {
        $quoted = preg_quote($name, '/');
        $pattern = '/\{\{\s*'.$quoted.'\s*(?:[|}?])|\$!?\{?'.$quoted.'\b/';

        Assert::assertMatchesRegularExpression($pattern, $email->html, \sprintf('The e-mail has no substitution "%s"', $name));
    }

    /**
     * The unsubscribe link of the mail service: without it the mail service adds its own unsubscribe block.
     */
    public static function assertEmailHasUnsubscribeLink(RenderedEmail $email): void
    {
        Assert::assertMatchesRegularExpression(
            '/href="(?:\{\{\s*UnsubscribeUrl\s*\}\}|\$\{?UnsubscribeUrl\}?)"/',
            $email->html,
            'The e-mail has no unsubscribe link: <a href="{{ email_unsubscribe_url() }}">',
        );
    }

    /**
     * Smaller than the limit, KB: Gmail clips an e-mail over 102 KB.
     */
    public static function assertEmailSizeBelow(RenderedEmail $email, int $kilobytes = 102): void
    {
        Assert::assertLessThanOrEqual(
            $kilobytes * 1024,
            $email->size(),
            \sprintf('The e-mail is %.1f KB, over %d KB', $email->size() / 1024, $kilobytes),
        );
    }

    /**
     * The HTML is the same as the one of the snapshot file. A missing file is written (the test is skipped then);
     * EMAIL_SNAPSHOTS_UPDATE=1 rewrites them all.
     */
    public static function assertEmailMatchesSnapshot(RenderedEmail $email, string $file): void
    {
        if (!is_file($file) || '1' === getenv('EMAIL_SNAPSHOTS_UPDATE')) {
            $directory = \dirname($file);
            if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
                Assert::fail(\sprintf('Cannot create "%s"', $directory));
            }
            file_put_contents($file, $email->html);
            Assert::markTestSkipped(\sprintf('The snapshot "%s" is written, check it', $file));
        }

        Assert::assertSame(file_get_contents($file), $email->html, \sprintf(
            'The e-mail differs from the snapshot "%s"; EMAIL_SNAPSHOTS_UPDATE=1 rewrites it',
            $file,
        ));
    }

    /**
     * @param list<EmailWarning> $warnings
     *
     * @return list<string>
     */
    private static function describeWarnings(array $warnings): array
    {
        return array_map(static fn (EmailWarning $warning): string => (string) $warning, $warnings);
    }

    private static function normalizeSpaces(string $text): string
    {
        return trim((string) preg_replace('/[ \t\x{00A0}]+/u', ' ', str_replace("\u{200B}", '', $text)));
    }
}
