<?php

namespace Typefoundry\Letterpress\Tests\Infrastructure\Testing;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Infrastructure\Testing\EmailAssertions;
use Typefoundry\Letterpress\Inspection\Lint\EmailWarning;
use Typefoundry\Letterpress\RenderedEmail;
use Typefoundry\Letterpress\TemplateSyntax;

final class EmailAssertionsTest extends TestCase
{
    use EmailAssertions;

    public function testAssertions(): void
    {
        $email = new RenderedEmail(
            '<p>Hi {{Name}}</p><a href="https://a.test/track" class="lp-button">Track the <b>parcel</b></a>'
                .'<a href="{{UnsubscribeUrl}}">Unsubscribe</a>',
            "Hi {{Name}}\n\nTrack the parcel (https://a.test/track)",
            TemplateSyntax::SIMPLE,
            [new EmailWarning(EmailWarning::INFO, 'No preview text')],
        );

        self::assertEmailHasNoErrors($email);
        self::assertEmailHasNoWarnings($email);
        self::assertEmailHasWarning($email, 'preview');
        self::assertEmailContainsText($email, 'Track the parcel');
        self::assertEmailHasLink($email, 'https://a.test/track', 'Track the parcel');
        self::assertEmailHasSubstitution($email, 'Name');
        self::assertEmailHasUnsubscribeLink($email);
        self::assertEmailSizeBelow($email);
    }

    public function testFailureListsTheLinks(): void
    {
        $email = new RenderedEmail('<a href="https://a.test">Site</a>', '', TemplateSyntax::NONE);

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('"Site" → https://a.test');

        self::assertEmailHasLink($email, 'https://b.test');
    }
}
