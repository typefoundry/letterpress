<?php

namespace Typefoundry\Letterpress\Tests\Compatibility;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Infrastructure\Compatibility\CanIEmail;
use Typefoundry\Letterpress\Inspection\Compatibility\CompatibilityChecker;
use Typefoundry\Letterpress\Inspection\Compatibility\CompatibilityIssue;
use Typefoundry\Letterpress\Inspection\Compatibility\FeatureDetector;

final class CompatibilityCheckerTest extends TestCase
{
    public function testFeaturesOfCssAndHtml(): void
    {
        $found = (new FeatureDetector())->detect(<<<'HTML'
            <!DOCTYPE html>
            <html><head><style>
                @media (prefers-color-scheme: dark) { .card:hover > a { color: #fff !important; } }
            </style></head>
            <body>
                <div style="display: flex; gap: 8px; padding-inline: 1rem; background: var(--bg); width: calc(100% - 2px);">
                    <img src="https://example.com/a.webp" alt="" width="10">
                    <svg></svg>
                </div>
            </body></html>
            HTML);

        foreach ([
            'css-display-flex', 'css-gap', 'css-padding-inline-block', 'css-variables', 'css-unit-calc', 'css-unit-rem',
            'css-at-media', 'css-at-media-prefers-color-scheme', 'css-pseudo-class-hover', 'css-selector-child',
            'css-important', 'image-webp', 'html-svg', 'html-doctype', 'html-width', 'html-style',
        ] as $slug) {
            self::assertArrayHasKey($slug, $found, $slug);
        }
        self::assertStringContainsString('display: flex', $found['css-display-flex']['where']);
    }

    public function testTheCodeForOutlookAndTheValuesOfAttributesAreSkipped(): void
    {
        $found = (new FeatureDetector())->detect(
            '<!--[if mso]><table style="display: flex"><tr><td>x</td></tr></table><![endif]-->'
            .'<p class="height width" title="align">x</p>',
        );

        self::assertArrayNotHasKey('css-display-flex', $found);
        self::assertArrayNotHasKey('html-height', $found);
        self::assertArrayNotHasKey('html-align', $found);
    }

    public function testIssues(): void
    {
        $issues = (new CompatibilityChecker())->check('<div style="display: flex; color: #000;">x</div>');
        $bySlug = array_column(array_map(static fn (CompatibilityIssue $issue): array => [$issue->slug, $issue], $issues), 1, 0);

        self::assertArrayHasKey('css-display-flex', $bySlug);
        self::assertContains('Outlook · Windows', $bySlug['css-display-flex']->unsupported);
        self::assertTrue($bySlug['css-display-flex']->isUnsupported());
        self::assertGreaterThan(0, $bySlug['css-display-flex']->support);
        self::assertLessThan(100, $bySlug['css-display-flex']->support);
        // Only what some client lacks
        self::assertArrayNotHasKey('css-color', $bySlug);
        // The least supported first
        $supports = array_map(static fn (CompatibilityIssue $issue): int => $issue->support, $issues);
        $sorted = $supports;
        sort($sorted);
        self::assertSame($sorted, $supports);
    }

    public function testClients(): void
    {
        $checker = new CompatibilityChecker(new CanIEmail(), ['apple-mail', 'gmail.android']);

        self::assertSame(['apple-mail.ios', 'apple-mail.macos', 'gmail.android'], array_keys($checker->clients()));
        foreach ($checker->check('<div style="display: flex">x</div>') as $issue) {
            foreach ([...$issue->unsupported, ...array_keys($issue->partial)] as $client) {
                self::assertMatchesRegularExpression('/^(Apple Mail|Gmail · Android)/', $client);
            }
        }
    }

    public function testData(): void
    {
        $data = new CanIEmail();

        self::assertTrue($data->has('css-display-flex'));
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $data->updated());
        self::assertSame('Outlook · Windows', $data->clients()['outlook.windows']);
    }
}
