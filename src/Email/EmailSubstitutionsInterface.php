<?php

namespace Typefoundry\Letterpress\Email;

/**
 * The substitutions of a recipient, as "recipients[].substitutions" of the mail service: the preview fills an e-mail of the
 * simple, Liquid or Velocity syntax with them, "As received", and the Substitutions tab changes them.
 *
 *     #[AsEmail(template: 'emails/bonus.html.twig')]   // <Html syntax="simple">
 *     final readonly class BonusEmail implements EmailPreviewInterface, EmailSubstitutionsInterface
 *     {
 *         public static function previewSubstitutions(): array
 *         {
 *             return ['Name' => 'Ann', 'Bonus' => '350'];
 *         }
 *     }
 *
 * The values of Liquid and Velocity may be lists and objects: ['products' => [['title' => 'Headphones']]].
 */
interface EmailSubstitutionsInterface
{
    /**
     * @return array<string, mixed>
     */
    public static function previewSubstitutions(): array;
}
