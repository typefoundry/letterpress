<?php

namespace Typefoundry\Letterpress\Rendering;

/**
 * A component that writes its HTML in PHP, as a component of React Email does in JSX: the props are its public
 * properties, the content between its tags is $context->children(). The same HTML whatever template engine the
 * component is used in: <Button>, a Blade one.
 *
 * A component without it is rendered by a template of the engine (an anonymous component, a block).
 */
interface RendersHtml
{
    public function render(RenderContext $context): string;
}
