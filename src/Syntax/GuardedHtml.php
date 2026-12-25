<?php

namespace Typefoundry\Letterpress\Syntax;

/**
 * HTML with the constructions of the template engine replaced by placeholders, see SyntaxGuard.
 */
final readonly class GuardedHtml
{
    /**
     * @param array<string, string> $replacements placeholder → original construction
     * @param list<string>          $bareTokens   placeholders in the attribute list of a tag: the DOM makes them attr=""
     */
    public function __construct(
        public string $html,
        public array $replacements = [],
        public array $bareTokens = [],
    ) {
    }
}
