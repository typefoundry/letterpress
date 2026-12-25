<?php

namespace Typefoundry\Letterpress\Tests\Lint;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Inspection\Lint\ContentLinter;
use Typefoundry\Letterpress\Inspection\Lint\EmailWarning;
use Typefoundry\Letterpress\TemplateSyntax;

final class ContentLinterTest extends TestCase
{
    /**
     * @param array<string, mixed>|null $substitutions
     *
     * @return list<string>
     */
    private static function messages(string $html, TemplateSyntax $syntax, ?string $subject = null, ?array $substitutions = null, ?bool $darkMode = null): array
    {
        return array_map(static fn (EmailWarning $warning): string => $warning->level.': '.$warning->message, (new ContentLinter())->lint($html, $syntax, $subject, $substitutions, $darkMode));
    }

    public function testSubstitutionsOfThePreview(): void
    {
        $html = '<p>{{#if name}}{{name}}{{else}}x{{/if}} {{totl}} {{#each items}}{{title}}{{/each}}</p>';

        self::assertSame([
            'warning: Not in previewSubstitutions(): totl',
            'info: previewSubstitutions() has values the e-mail does not use: total',
        ], self::messages($html, TemplateSyntax::HANDLEBARS, 'Hello', ['name' => 'Ann', 'total' => '5', 'items' => []]));
        // No previewSubstitutions(): nothing to compare
        self::assertSame([], self::messages($html, TemplateSyntax::HANDLEBARS, 'Hello', []));
    }

    public function testMergeTagsInAnyCase(): void
    {
        self::assertSame([], self::messages('<p>*|FNAME|* *|IF:VIP|*x*|END:IF|*</p>', TemplateSyntax::MAILCHIMP, '*|fname|*', ['fname' => 'Ann', 'vip' => 'yes']));
    }

    public function testSubject(): void
    {
        self::assertSame(['warning: The subject is empty: mail clients show "(no subject)", spam filters do not like it'], self::messages('', TemplateSyntax::NONE, ' '));
        self::assertSame(['warning: A substitution in the subject of an e-mail without a template engine: the recipient sees it as it is'], self::messages('', TemplateSyntax::NONE, 'Hello, {{Name}}'));
        self::assertSame(['error: In the subject, {{#if}} is not closed by {{/if}}'], self::messages('', TemplateSyntax::HANDLEBARS, '{{#if vip}}VIP'));
        self::assertSame(['info: The subject is about 72 characters: a phone shows about 60, the end is cut'], self::messages('', TemplateSyntax::SIMPLE, '{{Name}}, '.str_repeat('a', 64)));
        // A subject with a condition: one branch is seen, its length is not known
        self::assertSame([], self::messages('', TemplateSyntax::VELOCITY, '#if($a)'.str_repeat('a', 50).'#{else}'.str_repeat('b', 50).'#end'));
    }

    public function testDarkMode(): void
    {
        self::assertSame(['info: The theme has no dark mode: Apple Mail and iOS show the e-mail light in their dark mode, Outlook and Gmail repaint it by themselves'], self::messages('', TemplateSyntax::NONE, darkMode: false));
        self::assertSame([], self::messages('', TemplateSyntax::NONE, darkMode: true));
    }
}
