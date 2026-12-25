<?php

namespace Typefoundry\Letterpress\Syntax;

/**
 * Substitutions the mail service fills in an e-mail of the "none" template engine too: ${UnsubscribeUrl}, $UnsubscribeUrl
 * and the system ones (${_ReadTrackUrl}, ${_RecipientAddress}). URL-encoded by the DOM in href, the mail service would neither
 * fill them nor find its unsubscribe link and would add its own unsubscribe block.
 */
final class SystemSubstitutionSpanFinder implements SpanFinderInterface
{
    private const PATTERN = '/\$(?:\{(?:UnsubscribeUrl|_ReadTrackUrl|_RecipientAddress)\}|(?:UnsubscribeUrl|_ReadTrackUrl|_RecipientAddress)(?![A-Za-z0-9_]))/';

    public function find(string $html): array
    {
        preg_match_all(self::PATTERN, $html, $matches, \PREG_OFFSET_CAPTURE);

        return array_map(
            static fn (array $match): SyntaxSpan => new SyntaxSpan($match[1], \strlen($match[0]), false),
            $matches[0],
        );
    }
}
