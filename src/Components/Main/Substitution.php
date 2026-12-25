<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;
use Typefoundry\Letterpress\Syntax\SubstitutionWriter;

/**
 * <Substitution name="Name" default="customer" />: a substitution of the mail service in the syntax of the e-mail,
 * so one template works with any template engine:
 * simple {{Name|customer}}, liquid {{ Name | default: "customer" }}, velocity #if($Name)${Name}#{else}customer#end,
 * handlebars {{#if Name}}{{Name}}{{else}}customer{{/if}}, mustache {{#Name}}{{.}}{{/Name}}{{^Name}}customer{{/Name}},
 * mailchimp *|Name|* without the default (it has none), none: the default.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Substitution')]
final class Substitution implements RendersHtml
{
    public string $name;

    public string $default = '';

    public function render(RenderContext $context): string
    {
        return SubstitutionWriter::write($context->syntax(), $this->name, $this->default);
    }
}
