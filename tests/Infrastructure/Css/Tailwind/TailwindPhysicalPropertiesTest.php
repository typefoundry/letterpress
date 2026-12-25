<?php

namespace Typefoundry\Letterpress\Tests\Infrastructure\Css\Tailwind;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Infrastructure\Css\Tailwind\TailwindCssProvider;

final class TailwindPhysicalPropertiesTest extends TestCase
{
    /**
     * @param array<string, string> $expected
     */
    #[DataProvider('properties')]
    public function testPhysical(string $property, string $value, array $expected): void
    {
        self::assertSame($expected, TailwindCssProvider::physical($property, $value));
    }

    /**
     * @return iterable<array{string, string, array<string, string>}>
     */
    public static function properties(): iterable
    {
        yield 'px-4' => ['padding-inline', '16px', ['padding-left' => '16px', 'padding-right' => '16px']];
        yield 'py' => ['padding-block', '8px 4px', ['padding-top' => '8px', 'padding-bottom' => '4px']];
        yield 'mx-auto' => ['margin-inline', 'auto', ['margin-left' => 'auto', 'margin-right' => 'auto']];
        yield 'ps-2' => ['padding-inline-start', '8px', ['padding-left' => '8px']];
        yield 'mb' => ['margin-block-end', '8px', ['margin-bottom' => '8px']];
        yield 'inset-x-0' => ['inset-inline', '0', ['left' => '0', 'right' => '0']];
        yield 'border-x' => ['border-inline-width', '1px', ['border-left-width' => '1px', 'border-right-width' => '1px']];
        yield 'border-s' => ['border-inline-start-width', '1px', ['border-left-width' => '1px']];
        yield 'rounded-ss' => ['border-start-start-radius', '4px', ['border-top-left-radius' => '4px']];
        yield 'calc' => ['padding-inline', 'calc(1px + 2px)', ['padding-left' => 'calc(1px + 2px)', 'padding-right' => 'calc(1px + 2px)']];
        yield 'physical' => ['padding', '4px', ['padding' => '4px']];
    }
}
