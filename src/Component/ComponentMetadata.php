<?php

namespace Typefoundry\Letterpress\Component;

final readonly class ComponentMetadata
{
    /**
     * @param class-string|null $class null: an anonymous component, the template only
     */
    public function __construct(
        public string $name,
        public string $template,
        public ?string $class = null,
    ) {
    }
}
