<?php

namespace Typefoundry\Letterpress\Tests\Rendering;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Components\Main\Body;
use Typefoundry\Letterpress\Components\Main\Container;
use Typefoundry\Letterpress\Components\Main\Html;
use Typefoundry\Letterpress\Components\Main\Img;
use Typefoundry\Letterpress\Rendering\ElementRenderer;

use function Typefoundry\Letterpress\h;

/**
 * A fluid image fits a phone without <style>: the Gmail app drops it for the accounts of other services.
 */
final class ImgWidthTest extends TestCase
{
    public function testAFluidImageIsNoWiderThanItsBoxWithoutTheStyleTag(): void
    {
        self::assertStringContainsString('max-width:100%', $this->img([]));
        self::assertStringContainsString('max-width:100%', $this->img(['width' => 300, 'fluid' => true]));
        // An icon, and an image with a height of its own, which would be squeezed
        self::assertStringNotContainsString('max-width', $this->img(['width' => 40]));
        self::assertStringNotContainsString('max-width', $this->img(['height' => 200]));
    }

    /**
     * @param array<string, mixed> $props
     */
    private function img(array $props): string
    {
        $html = (new ElementRenderer())->render(h(Html::class, [], h(Body::class, [], h(Container::class, [], h(Img::class, ['src' => 'https://a.test/a.png', 'alt' => 'A', ...$props])))))->html;
        self::assertSame(1, preg_match('/<img[^>]*>/', $html, $m));

        return $m[0];
    }
}
