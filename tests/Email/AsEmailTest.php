<?php

namespace Typefoundry\Letterpress\Tests\Email;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Email\AsEmail;

final class AsEmailTest extends TestCase
{
    public function testTheFolderIsTheOneOfTheTemplate(): void
    {
        self::assertSame('emails/orders', (new AsEmail('emails/orders/paid.html.twig'))->folder());
        self::assertSame('shop', (new AsEmail('@mail/shop/paid.html.twig'))->folder());
        self::assertNull((new AsEmail('paid.html.twig'))->folder());
    }

    public function testTheDirectoryGivenIsTheFolder(): void
    {
        self::assertSame('Orders/Payments', (new AsEmail('emails/orders/paid.html.twig', directory: '/Orders/Payments/'))->folder());
        self::assertNull((new AsEmail('emails/orders/paid.html.twig', directory: ''))->folder());
    }
}
