<?php

namespace Typefoundry\Letterpress\Email;

/**
 * The edge cases of an e-mail, as the stories of Storybook: e-mails break on an empty cart, forty items or a very
 * long name, not on the sample data. The preview shows a switch of them ("Default data" first), and
 * letterpress:export --scenarios writes each of them.
 *
 *     final readonly class OrderEmail implements EmailScenariosInterface
 *     {
 *         public static function previewProps(): array
 *         {
 *             return ['customerName' => 'Ann', 'items' => [['name' => 'Headphones', 'price' => 99.9]]];
 *         }
 *
 *         public static function previewScenarios(): array
 *         {
 *             return [
 *                 'Empty cart' => ['items' => []],
 *                 'A long name' => ['customerName' => 'Anna-Maria Konstantinopolskaya'],
 *             ];
 *         }
 *     }
 */
interface EmailScenariosInterface extends EmailPreviewInterface
{
    /**
     * The name of each scenario → the arguments of the constructor it changes, by name, over previewProps().
     *
     * @return array<string, array<string, mixed>>
     */
    public static function previewScenarios(): array;
}
