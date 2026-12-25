<?php

namespace Typefoundry\Letterpress\Tests\Css;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Css\CssUnits;

final class CssUnitsTest extends TestCase
{
    public function testRemBecomesPx(): void
    {
        self::assertSame(
            '.a { padding: 12px 20px 16px !important; margin: -8px 0; width: calc(24px + 8px); }',
            CssUnits::remToPx('.a { padding: .75rem 1.25rem 1rem !important; margin: -0.5rem 0; width: calc(1.5rem + 8px); }'),
        );
        self::assertSame('.a { font-size: 18px; }', CssUnits::remToPx('.a { font-size: 1rem; }', 18));
        // Not a length: a name, a color, an url
        self::assertSame('.p-1rem, #a1rem { background: url(x-2rem.png); }', CssUnits::remToPx('.p-1rem, #a1rem { background: url(x-2rem.png); }'));
    }

    public function testInStyleTagsOnly(): void
    {
        self::assertSame(
            '<style>@media (max-width: 600px) { .a { padding: 20px !important; } }</style><p style="padding: 1rem">a</p>',
            CssUnits::remToPxInStyleTags('<style>@media (max-width: 600px) { .a { padding: 1.25rem !important; } }</style><p style="padding: 1rem">a</p>'),
        );
    }
}
