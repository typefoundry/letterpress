<?php

namespace Typefoundry\Letterpress;

use Typefoundry\Letterpress\Rendering\Element;
use Typefoundry\Letterpress\Rendering\Raw;
use Typefoundry\Letterpress\Rendering\RendersHtml;
use Typefoundry\Letterpress\Rendering\Trusted;

if (!\function_exists(__NAMESPACE__.'\h')) {
    /**
     * A component of an e-mail written in PHP, as React.createElement():
     *
     *     h(Button::class, ['href' => $url, 'background' => 'success'], 'Pay '.$total)
     *
     * The props that are public properties of the class are its props, the others its HTML attributes
     * (class, style, id). The strings among the children are escaped.
     *
     * @param class-string         $component a class that writes its HTML in PHP (RendersHtml)
     * @param array<string, mixed> $props
     */
    function h(string $component, array $props = [], mixed ...$children): Element
    {
        return new Element($component, $props, array_values($children));
    }
}

if (!\function_exists(__NAMESPACE__.'\raw')) {
    /**
     * HTML put as it is, not escaped: only for HTML the application wrote.
     */
    function raw(string $html): Raw
    {
        return new Raw($html);
    }
}

if (!\function_exists(__NAMESPACE__.'\trusted')) {
    /**
     * A string the application wrote: the substitutions of the mail service in it are kept, h(Anchor::class, ['href' =>
     * trusted('{{UnsubscribeUrl}}')]). Never for the data of a user.
     */
    function trusted(string $value): Trusted
    {
        return new Trusted($value);
    }
}
