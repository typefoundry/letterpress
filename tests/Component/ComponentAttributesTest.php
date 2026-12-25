<?php

namespace Typefoundry\Letterpress\Tests\Component;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Component\ComponentAttributes;

final class ComponentAttributesTest extends TestCase
{
    public function testClassAndStyleAreJoined(): void
    {
        self::assertSame(
            'class="lp-row mb-9" style="width: 1px; color: red" id="a"',
            (string) (new ComponentAttributes(['class' => 'mb-9', 'style' => 'color: red', 'id' => 'a']))->defaults(['class' => 'lp-row', 'style' => 'width: 1px;']),
        );
    }

    public function testANullClassKeepsTheClassesOfTheComponent(): void
    {
        // class="{{ cond ? 'mb-9' : null }}" of a template
        self::assertSame(
            'class="lp-row" style="width: 1px;"',
            (string) (new ComponentAttributes(['class' => null, 'style' => false, 'id' => null]))->defaults(['class' => 'lp-row', 'style' => 'width: 1px;', 'id' => 'x']),
        );
    }
}
