<?php

namespace Typefoundry\Letterpress\Tests\Email;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Email\EmailPreview;
use Typefoundry\Letterpress\Email\EmailPreviewInterface;
use Typefoundry\Letterpress\Email\EmailScenariosInterface;
use Typefoundry\Letterpress\Email\EmailSubstitutionsInterface;

final readonly class CartEmail implements EmailScenariosInterface
{
    /**
     * @param list<string> $items
     */
    public function __construct(public string $name, public array $items)
    {
    }

    public static function previewProps(): array
    {
        return ['name' => 'Ann', 'items' => ['Jacket', 'Sunglasses']];
    }

    public static function previewScenarios(): array
    {
        return [
            'Empty cart' => ['items' => []],
            'A typo' => ['itmes' => []],
        ];
    }
}

final readonly class HelloEmail implements EmailPreviewInterface, EmailSubstitutionsInterface
{
    public static function previewSubstitutions(): array
    {
        return ['Name' => 'Ann', 'Items' => [['title' => 'Jacket']]];
    }

    public function __construct(public string $name)
    {
    }

    public static function previewProps(): array
    {
        return ['Ann'];
    }
}

/** The static methods without the interfaces */
final readonly class PlainEmail
{
    public function __construct(public string $name)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public static function previewProps(): array
    {
        return ['name' => 'Bob'];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function previewScenarios(): array
    {
        return ['Empty name' => ['name' => '']];
    }
}

final readonly class NoDataEmail
{
}

final class EmailPreviewTest extends TestCase
{
    public function testPreviewProps(): void
    {
        self::assertTrue(EmailPreview::has(HelloEmail::class));
        self::assertSame([], EmailPreview::scenarios(HelloEmail::class));
        // By position too
        self::assertSame('Ann', EmailPreview::create(HelloEmail::class)->name);
    }

    public function testSubstitutions(): void
    {
        self::assertSame(['Name' => 'Ann', 'Items' => [['title' => 'Jacket']]], EmailPreview::substitutions(HelloEmail::class));
        self::assertSame([], EmailPreview::substitutions(CartEmail::class));
    }

    public function testScenarios(): void
    {
        self::assertSame(['Empty cart', 'A typo'], EmailPreview::scenarios(CartEmail::class));

        $email = EmailPreview::create(CartEmail::class, 'Empty cart');

        // Only what the scenario changes
        self::assertInstanceOf(CartEmail::class, $email);
        self::assertSame([], $email->items);
        self::assertSame('Ann', $email->name);
    }

    public function testWithoutTheInterfaces(): void
    {
        self::assertTrue(EmailPreview::has(PlainEmail::class));
        self::assertSame(['Empty name'], EmailPreview::scenarios(PlainEmail::class));
        self::assertSame('', EmailPreview::create(PlainEmail::class, 'Empty name')->name);
    }

    public function testNoData(): void
    {
        self::assertFalse(EmailPreview::has(NoDataEmail::class));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Implement Typefoundry\Letterpress\Email\EmailPreviewInterface in');

        EmailPreview::create(NoDataEmail::class);
    }

    public function testUnknownScenario(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('No preview scenario "Full cart"');

        EmailPreview::create(CartEmail::class, 'Full cart');
    }

    public function testUnknownArgument(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('changes "itmes": not an argument of its constructor ("name", "items")');

        EmailPreview::create(CartEmail::class, 'A typo');
    }
}
