<?php

namespace Typefoundry\Letterpress\Tests\Css;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Css\SafeClassNames;

final class SafeClassNamesTest extends TestCase
{
    public function testTheClassesAndTheirSelectorsAreRenamed(): void
    {
        $html = (new SafeClassNames())->rename(
            '<html><head><style>@media (max-width: 600px) { .mobile\:mt-0 { margin-top: 0 !important; } '
            .'.mobile\:\!block, .a .w-1\/2 { display: block !important; } .\32 xl\:p-4 { padding: 4px; } '
            .'.x { background: url(a.png); padding: .5em; } }</style></head>'
            .'<body><p class="lead mobile:mt-0 mobile:!block">a</p><td class=\'w-1/2 2xl:p-4\'>b</td>'
            .'<!--[if mso]><td class="mobile:mt-0"><![endif]--></body></html>',
        );

        self::assertStringContainsString('.mobile-mt-0 { margin-top: 0 !important; }', $html);
        self::assertStringContainsString('.mobile-i-block, .a .w-1-2 { display: block', $html);
        self::assertStringContainsString('._2xl-p-4 { padding: 4px; }', $html);
        self::assertStringContainsString('.x { background: url(a.png); padding: .5em; }', $html);
        self::assertStringContainsString('<p class="lead mobile-mt-0 mobile-i-block">', $html);
        self::assertStringContainsString("<td class='w-1-2 _2xl-p-4'>", $html);
        self::assertStringContainsString('<!--[if mso]><td class="mobile-mt-0">', $html);
        self::assertStringNotContainsString('\\', $html);
    }

    public function testANewNameIsNotAClassOfTheHtml(): void
    {
        $html = (new SafeClassNames())->rename('<style>.mobile\:p-4 { padding: 4px; } .mobile-p-4 { color: red; }</style><p class="mobile:p-4 mobile-p-4">a</p>');

        self::assertStringContainsString('<p class="mobile-p-4-2 mobile-p-4">', $html);
        self::assertStringContainsString('.mobile-p-4-2 { padding: 4px; } .mobile-p-4 { color: red; }', $html);
    }

    public function testClassAttributeSelectorsFollowTheNames(): void
    {
        $html = (new SafeClassNames())->rename('<style>.lp-hr:not([class*="dark:border-"]) { color: red; }</style><hr class="lp-hr dark:border-x">');

        self::assertStringContainsString('.lp-hr:not([class*="dark-border-"])', $html);
        self::assertStringContainsString('class="lp-hr dark-border-x"', $html);
    }

    public function testAnHtmlWithSafeNamesStaysAsItIs(): void
    {
        $html = '<style>.a\:b { color: red; }</style><p class="lead">a</p>';

        self::assertSame($html, (new SafeClassNames())->rename($html));
    }
}
