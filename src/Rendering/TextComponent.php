<?php

namespace Typefoundry\Letterpress\Rendering;

/**
 * A text (Text, H1…H6, A): without a color it takes the one of the box around, a class of its own that gives a
 * color keeps it.
 */
interface TextComponent extends RendersHtml
{
    /**
     * Its tag, for the rules of the stylesheets with one: p.lead, a.cta.
     */
    public static function tag(): string;
}
