<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;
use Typefoundry\Letterpress\Rendering\State\StackContext;

/**
 * <Hr />: a divider.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Hr')]
final class Hr implements RendersHtml
{
    public function render(RenderContext $context): string
    {
        $a = $context->attributes();
        // In a box with a gap the gap is the space around it: no margins of its own
        $flush = $context->inherited(RenderContext::STACK) instanceof StackContext ? ' lp-flush' : '';

        // The dark color of the line by the class of the token: a rule of a class (hr.rule) wins over it. A line with a
        // dark color of its own (dark:border-primary) does not take it
        $dark = $context->theme()->colorClass('border', 'border');
        $dark = '' === $dark || str_contains((string) $a->get('class', ''), 'dark:border-') ? '' : ' '.$dark;

        return '<hr '.$a->defaults(['class' => 'lp-hr'.$flush.$dark]).'>';
    }
}
