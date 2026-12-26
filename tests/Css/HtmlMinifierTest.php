<?php

namespace Typefoundry\Letterpress\Tests\Css;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Css\HtmlMinifier;

final class HtmlMinifierTest extends TestCase
{
    public function testMinify(): void
    {
        $html = <<<'HTML'
            <html>
              <head>
                <style>
                  /* mobile */
                  @media (max-width: 600px) {
                    .a { color: red; }
                  }
                </style>
              </head>
              <body>
                <!-- a comment -->
                <!--[if mso]><table width="600"><tr><td><![endif]-->
                <table>
                  <tr>
                    <td>
                      <b>Hello</b> <i>{{Name}}</i>,   {% if vip %}VIP{% endif %}
                    </td>
                  </tr>
                </table>
                <pre>  keep
                  this  </pre>
              </body>
            </html>
            HTML;

        self::assertSame(
            '<html><head><style>@media (max-width:600px){.a{color:red} }</style></head><body>'
                .'<!--[if mso]><table width="600"><tr><td><![endif]-->'
                .'<table><tr><td><b>Hello</b> <i>{{Name}}</i>, {% if vip %}VIP{% endif %}</td></tr></table>'
                // The heredoc takes off the indentation of its closing line: 6 spaces are left in <pre>, kept as they are
                ."<pre>  keep\n      this  </pre></body></html>",
            (new HtmlMinifier())->minify($html),
        );
    }

    public function testNoSpaceBetweenTheColumnsOfARow(): void
    {
        $html = (new HtmlMinifier(compactAttributes: false))->minify('<div class="lp-row"><div>A</div><!--[if mso]></td><![endif]-->'."\n  "
            .'<!--[if mso]><td><![endif]--><div>B</div></div><pre>a</pre> <!--[if mso]>x<![endif]-->');

        self::assertSame('<div class="lp-row"><div>A</div><!--[if mso]></td><![endif]--><!--[if mso]><td><![endif]--><div>B</div></div><pre>a</pre> <!--[if mso]>x<![endif]-->', $html);
        // Text between a comment and a tag stays apart
        self::assertSame('<b>a</b> <!--[if mso]>x<![endif]--> c', (new HtmlMinifier())->minify('<b>a</b> <!--[if mso]>x<![endif]--> c'));
    }

    public function testKeepsDownlevelRevealedComments(): void
    {
        self::assertSame(
            '<!--[if !mso]><!--><div>x</div><!--<![endif]-->',
            (new HtmlMinifier())->minify("<!--[if !mso]><!-->\n  <div>x</div>\n<!--<![endif]-->"),
        );
    }

    public function testTheClassesNoCssNamesAreRemoved(): void
    {
        $minify = static fn (string $body, string $css = '', string $also = ''): string => str_replace('<style>'.$css.'</style>', '', (new HtmlMinifier())->minify('<style>'.$css.'</style>'.$body, $also));

        self::assertSame('<p class="lead">a</p>', $minify('<p class="lp-text lead lp-flush">a</p>'));
        self::assertSame('<p>a</p>', $minify('<p class="lp-text lp-flush">a</p>'));
        // Named by the CSS, in a <style> of <Raw> or of Outlook too
        self::assertSame('<p class="lp-text">a</p>', $minify('<p class="lp-text lp-flush">a</p>', '.lp-text{color:red}'));
        self::assertSame('<p>a</p>', $minify('<p class="lp-text">a</p>', '.lp-text-big{color:red}'));
        self::assertSame('<p class="lp-text">a</p>', $minify('<p class="lp-text">a</p>', '', '<!--[if mso]><style>.lp-text{color:red}</style><![endif]-->'));
        self::assertSame('<p class="lp-text">a</p>', $minify('<p class="lp-text">a</p>', '[class^=lp-t]{color:red}'));
        // The checks of a built e-mail look for them
        self::assertSame('<table class="lp-table"></table>', $minify('<table class="lp-table"></table>'));
        // A construction of a template engine, a text about HTML
        self::assertSame('<p class="{% if a %}vip{% endif %}">a</p>', $minify('<p class="lp-text {% if a %}vip{% endif %}">a</p>'));
        self::assertSame('<p>class="lp-text" style="color: red;"</p>', $minify('<p>class="lp-text" style="color: red;"</p>'));
    }

    public function testTheStylesAreCompact(): void
    {
        $style = static fn (string $style): string => substr((new HtmlMinifier())->minify('<p style="'.$style.'">'), 10, -2);

        self::assertSame('color:red;margin:0 auto', $style('color: red; margin: 0 auto;'));
        self::assertSame("font-family:'Open Sans',Arial", $style("font-family: 'Open Sans',Arial;"));
        self::assertSame('font-family:&quot;Open Sans&quot;', $style('font-family: &quot;Open Sans&quot;;'));
        self::assertSame('font-family:&quot;Open Sans&quot;', $style('font-family: &quot;Open Sans&quot;'));
        self::assertSame("content: 'a: b; c';", $style("content: 'a: b; c';"));
        self::assertSame('width: {{ w ; px }};', $style('width: {{ w ; px }};'));
        self::assertSame('background: url(data:image/png; base64);', $style('background: url(data:image/png; base64);'));
    }

    public function testNoTwoClosingBracesInTheStyles(): void
    {
        // Outlook.com and the Outlook apps drop every rule after "}}"; a variable of the mail service is not one
        self::assertSame(
            '<style>@media print{.a{color:{{Color}}} }.b{color:{{Two}}}</style>',
            (new HtmlMinifier())->minify('<style>@media print { .a { color: {{Color}}; } } .b { color: {{ Two }}; }</style>'),
        );
    }
}
