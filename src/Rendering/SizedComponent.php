<?php

namespace Typefoundry\Letterpress\Rendering;

/**
 * A component whose width or height classes are its props: h-6 of a Br is its height, mobile:w-1/2 of a Column
 * its mobile:width. Of the other components they stay CSS (w-full of a Button).
 */
interface SizedComponent extends RendersHtml
{
    /**
     * Its props of a width or a height: width, mobileWidth, height, mobileHeight.
     *
     * @return list<'width'|'mobileWidth'|'height'|'mobileHeight'|'marginLeft'>
     */
    public static function sizeProps(): array;
}
