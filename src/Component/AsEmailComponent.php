<?php

namespace Typefoundry\Letterpress\Component;

/**
 * An e-mail component with a PHP class: <twig:{name}> renders {template}.
 * The name and the template are given explicitly, nothing is derived from the class name.
 *
 * Public properties are filled from the props of the same name (after mount() takes its arguments)
 * and are variables of the template, the object itself is "this". Other props go to "attributes".
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsEmailComponent
{
    /**
     * @param string|null $name     of the tag: <twig:{name}>; null: the short name of the class
     * @param string|null $template null: {name}.html.twig in the directory of the anonymous components,
     *                              "components/Button.html.twig"
     */
    public function __construct(
        public ?string $name = null,
        public ?string $template = null,
    ) {
    }
}
