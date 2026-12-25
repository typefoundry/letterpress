<?php

namespace Typefoundry\Letterpress;

/**
 * Template engine of the built e-mail: simple, Velocity and Liquid are the values of the "template_engine" parameter of
 * the API of Unisender Go, the others the languages of Amazon SES, Postmark, Mailchimp. Its constructions are
 * kept intact while the CSS is inlined, the sending service fills them in.
 */
enum TemplateSyntax: string
{
    /** {{Name}}, {{Name|default}}, {{Name|{{Fallback}}}} */
    case SIMPLE = 'simple';
    /** Apache Velocity: $name, $!{name}, #if(...) ... #end */
    case VELOCITY = 'velocity';
    /** Liquid: {{ name }}, {% if %} ... {% endif %} */
    case LIQUID = 'liquid';
    /** Handlebars, the templates of Amazon SES, Mandrill: {{name}}, {{{html}}}, {{#if x}} ... {{/if}} */
    case HANDLEBARS = 'handlebars';
    /** Mustache, the templates of Postmark (Mustachio): {{name}}, {{#items}} ... {{/items}}, {{^vip}} ... {{/vip}} */
    case MUSTACHE = 'mustache';
    /** The merge tags of Mailchimp and Mandrill: *|FNAME|*, *|IF:VIP|* ... *|ELSE:|* ... *|END:IF|*; no defaults */
    case MAILCHIMP = 'mailchimp';
    /** Plain HTML, nothing to keep */
    case NONE = 'none';
}
