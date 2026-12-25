<?php

namespace Typefoundry\Letterpress\Tests\Infrastructure\Css\Tailwind;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Infrastructure\Css\Tailwind\OklchColorConverter;
use Typefoundry\Letterpress\Infrastructure\Css\Tailwind\TailwindCssProvider;

final class OklchColorConverterTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideValues(): iterable
    {
        // The hex values of the Tailwind 4 palette
        yield 'blue-500' => ['oklch(62.3% .214 259.815)', '#2b7fff'];
        yield 'red-500 at 50%' => ['oklch(63.7% .237 25.331 / 50%)', '#fb2c3680'];
        yield 'white' => ['oklch(100% 0 0)', '#ffffff'];
        yield 'black' => ['oklch(0% 0 none)', '#000000'];
        yield 'inside a value' => ['1px solid oklch(100% 0 0)', '1px solid #ffffff'];
        yield 'not a plain number' => ['oklch(var(--l) 0 0)', 'oklch(var(--l) 0 0)'];
    }

    #[DataProvider('provideValues')]
    public function testConvertValue(string $value, string $expected): void
    {
        self::assertSame($expected, OklchColorConverter::convertValue($value));
    }

    public function testEscapeClassName(): void
    {
        self::assertSame('sm\:w-1\/2', TailwindCssProvider::escapeClassName('sm:w-1/2'));
        self::assertSame('bg-\[\#f4f4f5\]', TailwindCssProvider::escapeClassName('bg-[#f4f4f5]'));
        self::assertSame('\32 xl\:p-4', TailwindCssProvider::escapeClassName('2xl:p-4'));
    }

    public function testSplitVariants(): void
    {
        self::assertSame(['sm', 'hover', 'p-4'], TailwindCssProvider::splitVariants('sm:hover:p-4'));
        self::assertSame(['bg-[url(a:b)]'], TailwindCssProvider::splitVariants('bg-[url(a:b)]'));
    }
}
