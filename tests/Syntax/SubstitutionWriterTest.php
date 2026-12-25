<?php

namespace Typefoundry\Letterpress\Tests\Syntax;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Syntax\SubstitutionWriter;
use Typefoundry\Letterpress\Syntax\SyntaxGuard;
use Typefoundry\Letterpress\TemplateSyntax;

final class SubstitutionWriterTest extends TestCase
{
    /**
     * @return iterable<string, array{TemplateSyntax, string, string, string}>
     */
    public static function provideSubstitutions(): iterable
    {
        yield 'simple' => [TemplateSyntax::SIMPLE, 'Name', '', '{{Name}}'];
        yield 'simple with default' => [TemplateSyntax::SIMPLE, 'Name', 'dear <customer>', '{{Name|dear &lt;customer&gt;}}'];
        yield 'liquid' => [TemplateSyntax::LIQUID, 'order.number', '', '{{ order.number }}'];
        yield 'liquid with default' => [TemplateSyntax::LIQUID, 'Name', 'customer', '{{ Name | default: "customer" }}'];
        yield 'liquid with a double quote' => [TemplateSyntax::LIQUID, 'Name', 'a"b', "{{ Name | default: 'a&quot;b' }}"];
        yield 'velocity' => [TemplateSyntax::VELOCITY, 'Name', '', '$!{Name}'];
        yield 'velocity with default' => [
            TemplateSyntax::VELOCITY,
            'Name',
            '$5 #1',
            "#if(\$Name)\${Name}#{else}\u{E024}5 \u{E023}1#end",
        ];
        yield 'handlebars' => [TemplateSyntax::HANDLEBARS, 'order.number', '', '{{order.number}}'];
        yield 'handlebars with default' => [TemplateSyntax::HANDLEBARS, 'Name', 'dear <customer>', '{{#if Name}}{{Name}}{{else}}dear &lt;customer&gt;{{/if}}'];
        yield 'mustache' => [TemplateSyntax::MUSTACHE, 'Name', '', '{{Name}}'];
        yield 'mustache with default' => [TemplateSyntax::MUSTACHE, 'Name', 'customer', '{{#Name}}{{.}}{{/Name}}{{^Name}}customer{{/Name}}'];
        yield 'mailchimp: no default' => [TemplateSyntax::MAILCHIMP, 'FNAME', 'customer', '*|FNAME|*'];
        yield 'none: the default' => [TemplateSyntax::NONE, 'Name', 'customer', 'customer'];
    }

    #[DataProvider('provideSubstitutions')]
    public function testWrite(TemplateSyntax $syntax, string $name, string $default, string $expected): void
    {
        self::assertSame($expected, SubstitutionWriter::write($syntax, $name, $default));
    }

    public function testSimpleNameIsChecked(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SubstitutionWriter::write(TemplateSyntax::SIMPLE, 'order.number');
    }

    public function testLiquidDefaultWithBothQuotes(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SubstitutionWriter::write(TemplateSyntax::LIQUID, 'Name', 'a"b\'c');
    }

    public function testMergeTagNameIsChecked(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SubstitutionWriter::write(TemplateSyntax::MAILCHIMP, 'order.number');
    }

    public function testHandlebarsDefaultWithBraces(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SubstitutionWriter::write(TemplateSyntax::HANDLEBARS, 'Name', 'a {{b}}');
    }

    public function testUnsubscribeUrlOfTheOtherServices(): void
    {
        self::assertSame('{{amazonSESUnsubscribeUrl}}', SubstitutionWriter::unsubscribeUrl(TemplateSyntax::HANDLEBARS));
        // The service is of Handlebars only
        self::assertSame('{{{ pm:unsubscribe }}}', SubstitutionWriter::unsubscribeUrl(TemplateSyntax::MUSTACHE));
        self::assertSame('*|UNSUB|*', SubstitutionWriter::unsubscribeUrl(TemplateSyntax::MAILCHIMP));
    }

    public function testUnsubscribeUrl(): void
    {
        self::assertSame('{{UnsubscribeUrl}}', SubstitutionWriter::unsubscribeUrl(TemplateSyntax::SIMPLE));
        self::assertSame('{{UnsubscribeUrl}}', SubstitutionWriter::unsubscribeUrl(TemplateSyntax::LIQUID));
        self::assertSame('${UnsubscribeUrl}', SubstitutionWriter::unsubscribeUrl(TemplateSyntax::VELOCITY));
        // The mail service takes the Velocity form for "none"
        self::assertSame('${UnsubscribeUrl}', SubstitutionWriter::unsubscribeUrl(TemplateSyntax::NONE));
    }

    public function testNoneKeepsSystemSubstitutions(): void
    {
        $guard = new SyntaxGuard();
        $html = '<a href="${UnsubscribeUrl}">x</a> $UnsubscribeUrl ${_RecipientAddress} $UnsubscribeUrlX $price';
        $guarded = $guard->protect($html, TemplateSyntax::NONE);

        self::assertSame(['${UnsubscribeUrl}', '$UnsubscribeUrl', '${_RecipientAddress}'], array_values($guarded->replacements));
        self::assertSame($html, $guard->restore($guarded->html, $guarded));
    }
}
