<?php

namespace Typefoundry\Letterpress\Syntax;

/**
 * The merge tags of Mailchimp and Mandrill: *|FNAME|*, *|UNSUB|*, and the conditions *|IF:VIP|*, *|IFNOT:VIP|*,
 * *|ELSEIF:X=1|*, *|ELSE:|*, *|END:IF|*, *|INTERESTED:…|* … *|END:INTERESTED|*, which may stand between table rows.
 */
final class MergeTagSpanFinder implements SpanFinderInterface
{
    private const PATTERN = '/\*\|([^|*\r\n]{1,200})\|\*/';
    private const DIRECTIVE_PATTERN = '/^(?:IF|IFNOT|ELSEIF|ELSE|END|INTERESTED):/';

    public function find(string $html): array
    {
        preg_match_all(self::PATTERN, $html, $matches, \PREG_OFFSET_CAPTURE);

        $spans = [];
        foreach ($matches[0] as $index => $match) {
            $spans[] = new SyntaxSpan($match[1], \strlen($match[0]), 1 === preg_match(self::DIRECTIVE_PATTERN, trim($matches[1][$index][0])));
        }

        return $spans;
    }
}
