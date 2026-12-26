<?php

namespace Typefoundry\Letterpress\Components;

/**
 * A block hidden until a rule of <head> shows it (display: table): <MobileOnly>, <DarkOnly>, the dark image of <Img>.
 * A table and not a <div>: a message forwarded in the new Outlook loses the display: none of a <div>, not of a table.
 *
 * @internal
 */
final class HiddenBlock
{
    public static function html(string $class, string $content, string $attributes = ''): string
    {
        return '<!--[if !mso]><!--><table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" class="'.$class.'" style="display: none; mso-hide: all;"><tr><td>'
            .('' === trim($attributes) ? $content : '<div '.$attributes.'>'.$content.'</div>')
            .'</td></tr></table><!--<![endif]-->';
    }
}
