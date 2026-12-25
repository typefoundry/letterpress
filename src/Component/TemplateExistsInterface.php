<?php

namespace Typefoundry\Letterpress\Component;

/**
 * Whether a template of a component exists, in the template engine: ComponentRegistry asks it to choose between an
 * anonymous template of the application and a fallback one, and to say that <Buton> is unknown.
 */
interface TemplateExistsInterface
{
    public function exists(string $template): bool;
}
