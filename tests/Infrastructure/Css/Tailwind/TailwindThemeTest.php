<?php

namespace Typefoundry\Letterpress\Tests\Infrastructure\Css\Tailwind;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Infrastructure\Css\Tailwind\TailwindCssProvider;

final class TailwindThemeTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function utilities(): iterable
    {
        // The spacing of the theme: p-md, gap-lg
        yield 'p-md' => ['p-md', 'padding: 16px'];
        yield 'gap-lg' => ['gap-lg', 'gap: 24px'];
        // Tailwind as it is, though the theme has a spacing "none", "sm", "xl"
        yield 'leading-none' => ['leading-none', 'line-height: 1'];
        yield 'max-w-sm' => ['max-w-sm', 'max-width: 384px'];
        yield 'w-xl' => ['w-xl', 'width: 576px'];
        yield 'max-w-none' => ['max-w-none', 'max-width: none'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('utilities')]
    public function testUtility(string $class, string $declaration): void
    {
        if (!class_exists(\TailwindPHP\tw::class)) {
            self::markTestSkipped('tailwindphp/tailwindphp is not installed');
        }

        self::assertMatchesRegularExpression('/\{\s*'.preg_quote($declaration, '/').'\s*[;}]/', (new TailwindCssProvider())->getCss('<p class="'.$class.'"></p>'));
    }
}
