<?php

namespace Typefoundry\Letterpress\Email;

/**
 * An e-mail class with sample data: the preview (/_email) and letterpress:export build it with them,
 * like PreviewProps of React Email.
 *
 *     #[AsEmail(template: 'emails/order.html.twig')]
 *     final readonly class OrderEmail implements EmailPreviewInterface
 *     {
 *         public function __construct(public string $customerName, public array $items) {}
 *
 *         public static function previewProps(): array
 *         {
 *             return ['customerName' => 'Ann', 'items' => [['name' => 'Headphones', 'price' => 99.9]]];
 *         }
 *     }
 *
 * For the edge cases of the same data (an empty cart, a long name): EmailScenariosInterface.
 */
interface EmailPreviewInterface
{
    /**
     * The arguments of the constructor, by name or by position.
     *
     * @return array<array-key, mixed>
     */
    public static function previewProps(): array;
}
