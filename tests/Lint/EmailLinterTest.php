<?php

namespace Typefoundry\Letterpress\Tests\Lint;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Inspection\Lint\EmailLinter;
use Typefoundry\Letterpress\Inspection\Lint\EmailWarning;
use Typefoundry\Letterpress\TemplateSyntax;

final class EmailLinterTest extends TestCase
{
    public function testCleanEmail(): void
    {
        $html = '<html><head></head><body><div class="lp-preview">Hi</div>'
            .'<img src="https://a.test/logo.png" alt="Logo" width="120">'
            .'<a href="https://a.test">Site</a> <a href="{{UnsubscribeUrl}}">Unsubscribe</a></body></html>';

        self::assertSame([], (new EmailLinter())->lint($html, TemplateSyntax::SIMPLE));
    }

    public function testProblems(): void
    {
        $html = '<p style="display: flex; position: absolute">x</p><div style="color: var(--x)">y</div>'
            .'<img src="logo.png"><img src="https://a.test/a.png" alt="">'
            .'<a href="/account">Account</a><a href="#">Nothing</a><a href="[[x]]{{Url}}">ok</a>';

        $warnings = (new EmailLinter())->lint($html, TemplateSyntax::SIMPLE, mediaDropped: true);
        $messages = array_map(static fn (EmailWarning $warning): string => $warning->message, $warnings);

        self::assertContains('display: flex is not supported by Outlook and most mail clients: use <Row> and <Column>', $messages);
        self::assertContains('position is removed by Gmail and Outlook', $messages);
        self::assertContains('CSS variables are not supported by Gmail and Outlook: use the colors of the theme', $messages);
        self::assertContains('An image without alt', $messages);
        self::assertContains('The image "logo.png" has a relative URL: it is not loaded in an e-mail', $messages);
        self::assertContains('The link "/account" has a relative URL: it does not open from an e-mail', $messages);
        self::assertContains('A link without href', $messages);
        self::assertContains('The CSS has @media rules, but the e-mail has no <head>: they are dropped', $messages);
        self::assertContains('No unsubscribe link: the mail service adds its own unsubscribe block at the end of the e-mail, or refuses it', $messages);

        // Counted, not repeated: both images have no width
        $width = array_values(array_filter($warnings, static fn (EmailWarning $warning): bool => str_starts_with($warning->message, 'An image without the width')));
        self::assertSame(2, $width[0]->count);
    }

    /**
     * @return iterable<string, array{TemplateSyntax, string}>
     */
    public static function provideUnsubscribeLinks(): iterable
    {
        yield 'unisender' => [TemplateSyntax::VELOCITY, '<a href="${UnsubscribeUrl}">x</a>'];
        yield 'amazon ses' => [TemplateSyntax::HANDLEBARS, '<a href="{{amazonSESUnsubscribeUrl}}">x</a>'];
        yield 'postmark' => [TemplateSyntax::MUSTACHE, '<a href="{{{ pm:unsubscribe }}}">x</a>'];
        yield 'mailchimp' => [TemplateSyntax::MAILCHIMP, '<a href="*|UNSUB|*">x</a>'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideUnsubscribeLinks')]
    public function testUnsubscribeLinkOfTheMailService(TemplateSyntax $syntax, string $html): void
    {
        $messages = array_map(static fn (EmailWarning $warning): string => $warning->message, (new EmailLinter())->lint($html, $syntax));

        self::assertEmpty(array_filter($messages, static fn (string $message): bool => str_starts_with($message, 'No unsubscribe link')));
        // The link is a substitution, not a relative URL
        self::assertEmpty(array_filter($messages, static fn (string $message): bool => str_contains($message, 'relative URL')));
    }

    public function testPartialSupportHints(): void
    {
        $html = '<html><head><style>'
            ."@font-face { font-family: 'Brand'; src: url(https://a.test/b.woff2); }"
            .'.title { font-family: Brand; } .body { font-family: Brand, Arial, sans-serif; }'
            .'.cta:hover { color: #000; } .list:has(li) { color: #111; } @keyframes pulse { to { opacity: .5; } }'
            .'.hero { background-image: linear-gradient(#fff, #000); } .band { background-color: #333; background-image: linear-gradient(#444, #222); }'
            .'</style></head><body>'
            .'<div style="box-shadow: 0 1px 2px #000; margin-top: -8px; background-color: rgba(0,0,0,.1)">x</div>'
            .'<div style="margin: 0 auto; box-shadow: none; color: #ffffff">y</div>'
            .'<img src="https://a.test/logo.svg" alt="" width="10"><img src="https://a.test/photo.png?v=1.svgz" alt="" width="10">'
            .'</body></html>';

        $warnings = (new EmailLinter())->lint($html, TemplateSyntax::NONE);
        $levels = [];
        foreach ($warnings as $warning) {
            $levels[$warning->message] = [$warning->level, $warning->count];
        }

        self::assertSame([EmailWarning::INFO, 1], $levels['box-shadow and text-shadow are not shown by Outlook and Gmail: the design must not need them']);
        self::assertSame([EmailWarning::WARNING, 1], $levels['A negative margin is ignored by Outlook and some webmails: the blocks do not overlap there']);
        self::assertSame([EmailWarning::INFO, 1], $levels['A color with transparency (rgba(), #rrggbbaa): Outlook does not support it and drops the color']);
        self::assertSame([EmailWarning::INFO, 1], $levels[':hover and :focus work in Apple Mail and some webmails only, not in Outlook and the Gmail apps: the e-mail must look complete without them']);
        self::assertSame([EmailWarning::WARNING, 1], $levels[':has() is not supported by Gmail and Outlook: the rule does nothing there']);
        self::assertSame([EmailWarning::WARNING, 1], $levels['@keyframes: animations play in Apple Mail and iOS only, the others show the first frame']);
        // The band has a background color under its gradient
        self::assertSame([EmailWarning::WARNING, 1], $levels['A gradient without a background-color: Gmail and Outlook show no background']);
        self::assertSame([EmailWarning::WARNING, 1], $levels['An SVG image: Gmail and Outlook do not show it, the alt text is shown instead']);
        // .body has a fallback
        self::assertSame([EmailWarning::WARNING, 1], $levels['A web font without a fallback: Gmail and Outlook show Times New Roman']);
    }

    public function testSubstitutionsAndLayout(): void
    {
        $messages = static fn (string $html, TemplateSyntax $syntax): array => array_map(static fn (EmailWarning $warning): string => $warning->level.': '.$warning->message, (new EmailLinter())->lint($html, $syntax));

        self::assertContains('error: {{#each}} is not closed by {{/each}}: the mail service refuses the template or sends its code as text', $messages('<p>{{#each items}}{{title}}</p>', TemplateSyntax::HANDLEBARS));
        self::assertContains('warning: A substitution in an e-mail without a template engine: the recipient sees it as it is', $messages('<p>Hello, {{Name}}</p>', TemplateSyntax::NONE));
        self::assertNotContains('warning: A substitution in an e-mail without a template engine: the recipient sees it as it is', $messages('<p>{ a } 50% *bold*</p>', TemplateSyntax::NONE));

        $layout = $messages(
            '<html><head><style>'.str_repeat('.a{color:#000}', 1300).'</style></head><body>'
            .'<td style="background-image: url(https://a.test/bg.png)">x</td><td style="background: #333 url(https://a.test/bg.png)">y</td>'
            .'<img src="https://a.test/a.png" width="1200" alt=""><img src="https://a.test/b.png" width="600" alt="">'
            .'<p>Lorem ipsum dolor</p><!-- TODO in a comment is fine --></body></html>',
            TemplateSyntax::NONE,
        );
        self::assertContains('warning: A <style> of 17.8 KB: Gmail drops a <style> over 16 KB, with the rules for phones and the dark mode', $layout);
        self::assertContains('warning: A background image without a background-color: Outlook and the mail clients with the images off show no background', $layout);
        self::assertContains('warning: An image of 1200 px: wider than the e-mail, Outlook shows it so and the page scrolls sideways', $layout);
        self::assertContains('warning: "Lorem ipsum" in the text: a draft is left in the e-mail', $layout);
        self::assertCount(1, array_filter($layout, static fn (string $message): bool => str_contains($message, 'background image')));
    }

    public function testWhereTheCssIsFound(): void
    {
        $html = '<html><head><style>@supports (display: grid) { .a { color: red } } .card { display: grid; }</style></head>'
            .'<body><div class="lp-preview">p</div><a href="{{UnsubscribeUrl}}">u</a>'
            .'<td style="display: flex; gap: 8px">a</td><p style="width: calc(100% - 16px); font-size: 1.5rem">b</p>'
            .'<p style="display: flex">c</p></body></html>';

        $warnings = [];
        foreach ((new EmailLinter())->lint($html, TemplateSyntax::SIMPLE) as $warning) {
            $warnings[$warning->message] = $warning;
        }

        $flex = $warnings['display: flex is not supported by Outlook and most mail clients: use <Row> and <Column>'];
        // Counted; the hint is of the first one
        self::assertSame(2, $flex->count);
        self::assertSame('Found: <td style="display: flex; gap: 8px">', $flex->hint);
        self::assertSame('Found: <style>: .card { display: grid; }', $warnings['display: grid is not supported by Outlook and most mail clients: use <Row> and <Column>']->hint);
        self::assertArrayHasKey('calc(), min(), max() and clamp() are not supported by Outlook and old Gmail: use px or %', $warnings);
        self::assertArrayHasKey('rem, vh and vw are not supported by Outlook: use px', $warnings);
        self::assertArrayHasKey('@supports, @container and @layer are not supported by Gmail: it drops the whole <style>', $warnings);
    }

    public function testCalcForPhonesIsAllowed(): void
    {
        $html = '<html><head><style>@media only screen and (max-width: 600px) { .a { width: calc(100% - 16px) !important; } }</style></head>'
            .'<body><div class="lp-preview">p</div><a href="{{UnsubscribeUrl}}">u</a></body></html>';

        self::assertSame([], (new EmailLinter())->lint($html, TemplateSyntax::SIMPLE));
    }

    public function testUnsupportedElements(): void
    {
        $html = '<html><head><link rel="stylesheet" href="https://a.test/a.css"></head><body><div class="lp-preview">p</div>'
            .'<a href="{{UnsubscribeUrl}}">u</a><script>alert(1)</script><form><input name="q"></form>'
            .'<button>Buy</button><iframe src="https://a.test"></iframe><video src="https://a.test/v.mp4"></video>'
            .'<svg width="10"></svg><!--[if mso]><v:rect></v:rect><![endif]--></body></html>';

        $warnings = [];
        foreach ((new EmailLinter())->lint($html, TemplateSyntax::SIMPLE) as $warning) {
            $warnings[$warning->message] = $warning;
        }

        self::assertSame(EmailWarning::ERROR, $warnings['A <script>: mail clients remove it, some mark the e-mail as spam']->level);
        self::assertArrayHasKey('A form: most mail clients do not send it or remove it', $warnings);
        self::assertStringStartsWith('Use <Button href="...">', $warnings['A <button>: it does nothing in an e-mail']->hint);
        self::assertArrayHasKey('An <iframe>, <embed> or <object>: mail clients remove it', $warnings);
        self::assertArrayHasKey('A <video> or <audio>: only Apple Mail plays it, the others show nothing', $warnings);
        self::assertArrayHasKey('An <svg>: Gmail and Outlook do not show it', $warnings);
        self::assertArrayHasKey('A <link rel="stylesheet">: Gmail and Outlook do not load it', $warnings);
        self::assertCount(7, $warnings);
    }

    public function testGmailClipping(): void
    {
        $html = '<a href="{{UnsubscribeUrl}}">u</a>'.str_repeat('x', 103 * 1024);
        $warnings = (new EmailLinter())->lint($html, TemplateSyntax::SIMPLE);

        self::assertSame(EmailWarning::ERROR, $warnings[0]->level);
        self::assertStringContainsString('Gmail clips', $warnings[0]->message);
    }
}
