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
            '<html><head><style>@media (max-width:600px){.a{color:red}}</style></head><body>'
                .'<!--[if mso]><table width="600"><tr><td><![endif]-->'
                .'<table><tr><td><b>Hello</b> <i>{{Name}}</i>, {% if vip %}VIP{% endif %}</td></tr></table>'
                // The heredoc takes off the indentation of its closing line: 6 spaces are left in <pre>, kept as they are
                ."<pre>  keep\n      this  </pre></body></html>",
            (new HtmlMinifier())->minify($html),
        );
    }

    public function testNoSpaceBetweenTheColumnsOfARow(): void
    {
        $html = (new HtmlMinifier())->minify('<div class="lp-row"><div>A</div><!--[if mso]></td><![endif]-->'."\n  "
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
}
