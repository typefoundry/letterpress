<?php

namespace Typefoundry\Letterpress\Email;

/**
 * An e-mail as a class, like a component: $renderer->render(new OrderEmail($order)).
 *
 * The public properties are variables of the template, the object itself is "this":
 * {{ customerName }}, {{ this.total }}. What is of the whole e-mail is on <Html> of
 * its template: <Html theme="promo" syntax="simple" :utm="{utm_campaign: 'sale'}">.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsEmail
{
    /**
     * @param string      $template  the Twig template of the e-mail
     * @param string|null $directory its folder in the preview and the export: "Orders" or "Account/Onboarding";
     *                               null: the one of its template (emails/orders/paid.html.twig → emails/orders)
     */
    public function __construct(
        public string $template,
        public ?string $directory = null,
    ) {
    }

    /**
     * The folder of the e-mail: $directory, or the one of its template without the namespace of Twig; null: none.
     */
    public function folder(): ?string
    {
        if (null !== $this->directory) {
            return '' !== trim($this->directory, '/') ? trim($this->directory, '/') : null;
        }
        $directory = \dirname((string) preg_replace('~^@[^/]+/~', '', $this->template));

        return '.' === $directory || '' === $directory ? null : $directory;
    }
}
