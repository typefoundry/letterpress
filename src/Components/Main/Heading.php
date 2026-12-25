<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\Box;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\TextComponent;

/**
 * <Heading h2 class="title">: a heading, h1 by default; the level is an attribute without a value, h1…h6.
 *
 * - level: for a level computed in Twig, :level="depth + 1";
 * - the size is the one of the theme (--text-h2), no margins of its own;
 * - the look is CSS, of its class; without a color it takes the one of the box around.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Heading')]
final class Heading implements TextComponent
{
    public bool $h1 = false;

    public bool $h2 = false;

    public bool $h3 = false;

    public bool $h4 = false;

    public bool $h5 = false;

    public bool $h6 = false;

    /** 1…6, for a level computed in Twig: :level="depth + 1"; h1…h6 win over it */
    public int|string $level = '';

    /** Of the text: a token of the theme or a hex color; by default the one of the box around */
    public string $color = '';

    public string $darkColor = '';

    /** left | center | right */
    public string $align = '';

    public string $mobileAlign = '';

    public static function tag(): string
    {
        return 'h1';
    }

    public function render(RenderContext $context): string
    {
        $levels = array_keys(array_filter([1 => $this->h1, 2 => $this->h2, 3 => $this->h3, 4 => $this->h4, 5 => $this->h5, 6 => $this->h6]));
        if (\count($levels) > 1) {
            $context->warn(
                \sprintf('<Heading %s>: a heading has one level, h%d is taken', implode(' ', array_map(static fn (int $level): string => 'h'.$level, $levels)), $levels[0]),
                'Keep one of them.',
            );
        }
        $level = $levels[0] ?? (int) $this->level;
        if ([] === $levels && '' !== $this->level && ($level < 1 || $level > 6)) {
            $context->warn(\sprintf('<Heading level="%s">: the level is 1 to 6, h1 is taken', $this->level), 'Write h1…h6, or level="2".');
        }
        $tag = 'h'.($level >= 1 && $level <= 6 ? $level : 1);
        $text = Box::text($context, $this->color, $this->darkColor, $this->align, $this->mobileAlign);

        return '<'.$tag.' '.$context->attributes()->defaults(['class' => RenderContext::classes(['lp-heading lp-'.$tag, $text['class']]), 'style' => $text['style'] ?: null]).'>'.$context->children().'</'.$tag.'>';
    }
}
