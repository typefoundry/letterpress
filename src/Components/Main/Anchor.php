<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\Box;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\TextComponent;

/**
 * <Anchor href="..." class="more">: a link in the link color of the theme; it opens in a new tab, as a web mail client
 * would replace its own page otherwise. Its look is CSS, of its class: it does not take the color of the box around.
 *
 * Not <Link>: the IDEs parse it as the link tag of HTML, which has no closing tag, and take its closing tag for a mistake.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Anchor')]
final class Anchor implements TextComponent
{
    /** The address; without it, a warning, not an error */
    public string $href = '';

    public string $target = '_blank';

    /** A token of the theme or a hex color; the link color of the theme by default */
    public string $color = '';

    public string $darkColor = '';

    public static function tag(): string
    {
        return 'a';
    }

    public function render(RenderContext $context): string
    {
        $e = $context->e(...);
        $a = $context->attributes();

        if ('' === $this->href) {
            $context->warn('<Anchor> without href', 'Give the address: href="https://...".');
        }

        $t = $context->theme();

        return '<a href="'.$e($this->href).'" target="'.$e($this->target).'" '.$a->defaults([
            'class' => RenderContext::classes(['lp-link', '' !== $this->color ? $t->colorClass('color', $this->color) : '', Box::darkClass('color', $t, $this->darkColor)]),
            'style' => '' !== $this->color ? 'color: '.$t->color($this->color).';' : null,
        ]).'>'.$context->children().'</a>';
    }
}
