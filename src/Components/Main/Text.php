<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\Box;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\State\StackContext;
use Typefoundry\Letterpress\Rendering\TextComponent;

/**
 * <Text size="sm" class="muted">: a paragraph, in the font, the size and the color of the theme.
 *
 * - size: xs, sm, lg, xl, or a --text-<name> of the theme;
 * - the look is CSS, of its class; without a color it takes the one of the box around. In a box with a gap it has no
 *   margins.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Text')]
final class Text implements TextComponent
{
    /** Of the text: a token of the theme or a hex color; by default the one of the box around */
    public string $color = '';

    public string $darkColor = '';

    /** left | center | right */
    public string $align = '';

    public string $mobileAlign = '';

    /** A size of the text of the theme: xs, sm, lg, xl, or one of the theme (--text-eyebrow); '' → the base one */
    public string $size = '';

    public static function tag(): string
    {
        return 'p';
    }

    public function render(RenderContext $context): string
    {
        $text = Box::text($context, $this->color, $this->darkColor, $this->align, $this->mobileAlign);
        $size = '';
        if ('' !== $this->size) {
            if (isset($context->theme()->textSizes[$this->size])) {
                $size = 'lp-text-'.$this->size;
            } else {
                $context->warn(
                    \sprintf('<Text size="%s">: the theme has no such size of the text', $this->size),
                    \sprintf('The sizes: %s; give one more in the theme: --text-%s: 15px.', implode(', ', array_keys($context->theme()->textSizes)), $this->size),
                );
            }
        }
        // In a box with a gap the gap is the space between the paragraphs: no margins of their own
        $flush = $context->inherited(RenderContext::STACK) instanceof StackContext ? 'lp-flush' : '';

        return '<p '.$context->attributes()->defaults(['class' => RenderContext::classes(['lp-text', $size, $flush, $text['class']]), 'style' => $text['style'] ?: null]).'>'.$context->children().'</p>';
    }
}
