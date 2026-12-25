<?php

namespace Typefoundry\Letterpress\Rendering;

/**
 * A component in a tree of an e-mail written in PHP, as React.createElement(): its class, its props, its children.
 * Made by h(): h(Button::class, ['href' => $url], 'Pay').
 */
final readonly class Element
{
    /**
     * @param class-string         $component a class that writes its HTML in PHP (RendersHtml)
     * @param array<string, mixed> $props
     * @param list<mixed>          $children  strings (escaped), Raw, Element, lists of them; null and false are nothing
     */
    public function __construct(
        public string $component,
        public array $props = [],
        public array $children = [],
    ) {
    }
}
