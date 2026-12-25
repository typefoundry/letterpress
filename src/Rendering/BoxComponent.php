<?php

namespace Typefoundry\Letterpress\Rendering;

/**
 * A box: it has the props of Box (padding, background, color, border, radius, align, valign, with mobile: and dark:),
 * its class goes on its visible cell, and the classes of a CSS framework or of the stylesheets that say what a prop
 * says are that prop (p-8 is padding="32"). A component of the application can be one too.
 */
interface BoxComponent extends RendersHtml
{
}
