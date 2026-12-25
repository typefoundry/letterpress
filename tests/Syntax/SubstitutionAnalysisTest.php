<?php

namespace Typefoundry\Letterpress\Tests\Syntax;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Syntax\SubstitutionAnalysis;
use Typefoundry\Letterpress\TemplateSyntax;

final class SubstitutionAnalysisTest extends TestCase
{
    /**
     * @return iterable<string, array{TemplateSyntax, string, list<string>, list<string>}>
     */
    public static function provideNames(): iterable
    {
        yield 'simple: a default is not printed as it is' => [
            TemplateSyntax::SIMPLE,
            '<p>{{Name|customer}} {{Bonus}} <a href="{{UnsubscribeUrl}}">x</a></p>',
            ['Bonus'],
            ['Name', 'Bonus'],
        ];
        yield 'liquid: the loop variable is not a name, the list is' => [
            TemplateSyntax::LIQUID,
            '{% if vip %}VIP{% endif %}{{ name | default: "x" }} {{ code | upcase }}{% for p in products limit: 4 %}{{ p.title }}{% endfor %}{% assign t = total %}{{ t }}',
            ['code'],
            ['vip', 'name', 'code', 'products', 'total'],
        ];
        yield 'velocity' => [
            TemplateSyntax::VELOCITY,
            '#if($vip)VIP#end $!{name} #foreach($item in $order.items)$item.title#end #set($x = $total)$x',
            ['name'],
            ['vip', 'name', 'order', 'total'],
        ];
        yield 'handlebars: the names of an item and a guarded name' => [
            TemplateSyntax::HANDLEBARS,
            '{{#if name}}{{name}}{{else}}x{{/if}} {{total}} {{#each items}}{{title}} {{../currency}}{{/each}} {{insert city "default=Moscow"}} <a href="{{amazonSESUnsubscribeUrl}}">x</a>',
            ['total'],
            ['name', 'total', 'items', 'currency', 'city'],
        ];
        yield 'mustache: a section reads its value' => [
            TemplateSyntax::MUSTACHE,
            '{{#lines}}{{title}}{{/lines}}{{^lines}}-{{/lines}} {{order_number}} {{#bonus}}{{bonus}}{{/bonus}} {{{ pm:unsubscribe }}}',
            ['order_number'],
            ['lines', 'order_number', 'bonus'],
        ];
        yield 'mailchimp' => [
            TemplateSyntax::MAILCHIMP,
            '*|IF:VIP=yes|**|POINTS|**|END:IF|* *|FNAME|* *|UNSUB|* *|MC:SUBJECT|*',
            ['POINTS', 'FNAME'],
            ['VIP', 'POINTS', 'FNAME'],
        ];
    }

    /**
     * @param list<string> $printed
     * @param list<string> $mentioned
     */
    #[DataProvider('provideNames')]
    public function testNames(TemplateSyntax $syntax, string $source, array $printed, array $mentioned): void
    {
        $analysis = SubstitutionAnalysis::of($source, $syntax);

        self::assertEqualsCanonicalizing($printed, $analysis->printed);
        self::assertEqualsCanonicalizing($mentioned, $analysis->mentioned);
        self::assertSame([], $analysis->problems);
    }

    /**
     * @return iterable<string, array{TemplateSyntax, string, string}>
     */
    public static function provideProblems(): iterable
    {
        yield 'simple' => [TemplateSyntax::SIMPLE, '<p>{{Name</p>', 'A "{{" is not closed by "}}"'];
        yield 'liquid not closed' => [TemplateSyntax::LIQUID, '{% for p in products %}{{ p.title }}', '{% for %} is not closed by {% endfor %}'];
        yield 'liquid closed by another' => [TemplateSyntax::LIQUID, '{% if a %}{% endfor %}', '{% endfor %} closes {% if %}'];
        yield 'velocity' => [TemplateSyntax::VELOCITY, '#if($a)x', '1 #if or #foreach not closed by #end'];
        yield 'handlebars' => [TemplateSyntax::HANDLEBARS, '{{#each items}}{{title}}{{/if}}', '{{/if}} closes {{#each}}'];
        yield 'mustache' => [TemplateSyntax::MUSTACHE, '{{#lines}}{{title}}', '{{#lines}} is not closed by {{/lines}}'];
        yield 'mailchimp' => [TemplateSyntax::MAILCHIMP, '*|IF:VIP|*x', '*|IF:|* is not closed by *|END:IF|*'];
    }

    #[DataProvider('provideProblems')]
    public function testProblems(TemplateSyntax $syntax, string $source, string $problem): void
    {
        self::assertContains($problem, SubstitutionAnalysis::of($source, $syntax)->problems);
    }
}
