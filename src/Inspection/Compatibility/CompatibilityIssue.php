<?php

namespace Typefoundry\Letterpress\Inspection\Compatibility;

/**
 * A feature of the e-mail that some mail clients do not support, or support in part: from Can I email.
 */
final readonly class CompatibilityIssue
{
    /**
     * What Letterpress writes itself, in every e-mail or in its components, with a fallback: square corners, the
     * color under an image, the second font, the light mode, the desktop layout.
     */
    private const BUILT_IN = [
        'css-at-font-face', 'css-at-media', 'css-at-media-prefers-color-scheme', 'css-background',
        'css-background-image', 'css-background-position', 'css-background-repeat', 'css-background-size', 'css-border', 'css-border-radius',
        'css-box-sizing', 'css-color-scheme', 'css-direction', 'css-display', 'css-display-none',
        'css-float', 'css-font-size', 'css-font-weight', 'css-height', 'css-important', 'css-letter-spacing',
        'css-line-height', 'css-margin', 'css-max-height', 'css-max-width', 'css-opacity', 'css-outline', 'css-overflow',
        'css-padding', 'css-pseudo-class-last-child', 'css-pseudo-class-not', 'css-selector-adjacent-sibling',
        'css-selector-attribute', 'css-selector-chaining', 'css-selector-class', 'css-selector-descendant',
        'css-selector-grouping', 'css-selector-id', 'css-selector-type', 'css-table-layout', 'css-text-align',
        'css-text-decoration', 'css-text-decoration-line', 'css-text-transform', 'css-text-underline-offset',
        'css-white-space', 'css-width', 'css-word-break', 'html-align', 'html-background', 'html-body', 'html-dir',
        'html-height', 'html-lang', 'html-meta-color-scheme', 'html-role', 'html-style', 'html-target', 'html-width',
    ];

    /**
     * @param list<string>          $unsupported the clients that do not support it: "Outlook · Windows"
     * @param array<string, string> $partial     client → what it does not support, the notes of Can I email
     */
    public function __construct(
        /** "css-display-flex" */
        public string $slug,
        /** "display:flex" */
        public string $title,
        /** Of Can I email */
        public string $url,
        /** html, css, image */
        public string $category,
        /** 0-100: the clients that support it, a partial support counts half */
        public int $support,
        public array $unsupported,
        public array $partial,
        /** How many times it is in the e-mail */
        public int $count,
        /** The first place: <td style="...">, <style>: .a:hover */
        public string $where,
    ) {
    }

    public function isUnsupported(): bool
    {
        return [] !== $this->unsupported;
    }

    /**
     * Something the author of the e-mail may want to change: not what Letterpress writes, and more than a detail.
     */
    public function isToCheck(): bool
    {
        return !\in_array($this->slug, self::BUILT_IN, true) && $this->support < 90;
    }
}
