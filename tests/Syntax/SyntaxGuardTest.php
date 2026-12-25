<?php

namespace Typefoundry\Letterpress\Tests\Syntax;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Syntax\SyntaxGuard;
use Typefoundry\Letterpress\TemplateSyntax;

final class SyntaxGuardTest extends TestCase
{
    /**
     * @return iterable<string, array{TemplateSyntax, string, list<string>}>
     */
    public static function provideHtml(): iterable
    {
        yield 'simple' => [
            TemplateSyntax::SIMPLE,
            '<a href="{{Url}}">{{Name|{{Fallback}}}}</a>',
            ['{{Url}}', '{{Name|{{Fallback}}}}'],
        ];

        yield 'liquid' => [
            TemplateSyntax::LIQUID,
            '<table>{% for i in items %}<tr><td>{{ i.name }}</td></tr>{% endfor %}'
                .'{% raw %}{{ kept }}{% endraw %}</table>',
            ['{% for i in items %}', '{{ i.name }}', '{% endfor %}', '{% raw %}{{ kept }}{% endraw %}'],
        ];

        yield 'velocity' => [
            TemplateSyntax::VELOCITY,
            '<p>$100 #fff <a href="#top">top</a></p><table>#foreach($item in $order.items)'
                .'<tr><td>$item.name $!{item.price} $item.get("a").</td></tr>#end</table>'
                .'#if($a > 1)A#elseif($b)B#{else}C#end ## comment',
            [
                '#foreach($item in $order.items)', '$item.name', '$!{item.price}', '$item.get("a")', '#end',
                '#if($a > 1)', '#elseif($b)', '#{else}', '#end', '## comment',
            ],
        ];

        yield 'handlebars, with the unsubscribe link of Amazon SES' => [
            TemplateSyntax::HANDLEBARS,
            '<table>{{#each items}}<tr><td>{{name}} {{{html}}}</td></tr>{{/each}}</table>'
                .'{{!-- a }} comment --}}{{~#if vip~}}VIP{{else}}-{{/if}}<a href="{{amazonSESUnsubscribeUrl}}">x</a> 100%',
            ['{{#each items}}', '{{name}}', '{{{html}}}', '{{/each}}', '{{!-- a }} comment --}}', '{{~#if vip~}}', '{{else}}', '{{/if}}', '{{amazonSESUnsubscribeUrl}}'],
        ];

        yield 'mustache of Postmark' => [
            TemplateSyntax::MUSTACHE,
            '<table>{{#items}}<tr><td>{{name}}</td></tr>{{/items}}</table>{{^vip}}-{{/vip}}<a href="{{{ pm:unsubscribe }}}">x</a>',
            ['{{#items}}', '{{name}}', '{{/items}}', '{{^vip}}', '{{/vip}}', '{{{ pm:unsubscribe }}}'],
        ];

        yield 'mailchimp' => [
            TemplateSyntax::MAILCHIMP,
            '<table>*|IF:VIP=yes|*<tr><td>*|FNAME|*</td></tr>*|ELSE:|*<tr></tr>*|END:IF|*</table> 2*3 <a href="*|UNSUB|*">x</a>',
            ['*|IF:VIP=yes|*', '*|FNAME|*', '*|ELSE:|*', '*|END:IF|*', '*|UNSUB|*'],
        ];
    }

    public function testSectionsBetweenTableRowsAreComments(): void
    {
        $guard = new SyntaxGuard();

        self::assertMatchesRegularExpression('/^<table><!--lpph\w+--><tr><\/tr><!--lpph\w+--><\/table>$/', $guard->protect('<table>{{#each items}}<tr></tr>{{/each}}</table>', TemplateSyntax::HANDLEBARS)->html);
        self::assertMatchesRegularExpression('/^<table><!--lpph\w+--><tr><\/tr><!--lpph\w+--><\/table>$/', $guard->protect('<table>*|IF:A|*<tr></tr>*|END:IF|*</table>', TemplateSyntax::MAILCHIMP)->html);
        // A variable stays text: it is printed where it stands
        self::assertMatchesRegularExpression('/^<p>lpph\w+x<\/p>$/', $guard->protect('<p>{{name}}</p>', TemplateSyntax::MUSTACHE)->html);
    }

    /**
     * @param list<string> $constructions
     */
    #[DataProvider('provideHtml')]
    public function testProtectAndRestore(TemplateSyntax $syntax, string $html, array $constructions): void
    {
        $guard = new SyntaxGuard();
        $guarded = $guard->protect($html, $syntax);

        self::assertSame($constructions, array_values($guarded->replacements));
        foreach ($constructions as $construction) {
            self::assertStringNotContainsString($construction, $guarded->html);
        }
        self::assertSame($html, $guard->restore($guarded->html, $guarded));
    }

    public function testDirectiveBetweenTableRowsIsComment(): void
    {
        $guarded = (new SyntaxGuard())->protect('<table>{% for i in items %}<tr></tr>{% endfor %}</table>', TemplateSyntax::LIQUID);

        self::assertMatchesRegularExpression('/^<table><!--lpph\w+--><tr><\/tr><!--lpph\w+--><\/table>$/', $guarded->html);
    }

    public function testPlaceholderInAttributesIsPlain(): void
    {
        $guarded = (new SyntaxGuard())->protect('<a href="{% if a %}x{% endif %}">', TemplateSyntax::LIQUID);

        self::assertMatchesRegularExpression('/^<a href="lpph\w+xlpph\w+">$/', $guarded->html);
    }

    public function testBareTokenGetsNoEmptyValue(): void
    {
        $guard = new SyntaxGuard();
        $guarded = $guard->protect('<td {{Attr}}>x</td>', TemplateSyntax::SIMPLE);
        $token = $guarded->bareTokens[0];

        // The DOM writes an attribute without a value as attr=""
        self::assertSame('<td {{Attr}}>x</td>', $guard->restore(str_replace($token, $token.'=""', $guarded->html), $guarded));
    }

    public function testLostPlaceholder(): void
    {
        $guard = new SyntaxGuard();
        $guarded = $guard->protect('<p>{{Name}}</p>', TemplateSyntax::SIMPLE);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('"{{Name}}"');

        $guard->restore('<p></p>', $guarded);
    }

    public function testNoneKeepsHtml(): void
    {
        $guarded = (new SyntaxGuard())->protect('<p>{{Name}} $a #if(1)</p>', TemplateSyntax::NONE);

        self::assertSame('<p>{{Name}} $a #if(1)</p>', $guarded->html);
        self::assertSame([], $guarded->replacements);
    }
}
