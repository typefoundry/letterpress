<?php

namespace Typefoundry\Letterpress;

use Typefoundry\Letterpress\Inspection\Lint\EmailWarning;
use Typefoundry\Letterpress\Inspection\Profile\RenderProfile;

/**
 * The HTML and the text version of an e-mail: "body.html" and "body.plaintext" of the request to the mail service,
 * and what mail clients would show wrong in it.
 */
final readonly class RenderedEmail
{
    /**
     * @param list<EmailWarning> $warnings
     */
    public function __construct(
        public string $html,
        public string $text,
        /** "template_engine" of the request */
        public TemplateSyntax $syntax,
        public array $warnings = [],
        /** How it was built: the time of each step and of each component */
        public ?RenderProfile $profile = null,
    ) {
    }

    /**
     * Of the HTML, bytes: Gmail clips an e-mail over 102 KB.
     */
    public function size(): int
    {
        return \strlen($this->html);
    }

    /**
     * @return list<EmailWarning>
     */
    public function errors(): array
    {
        return array_values(array_filter(
            $this->warnings,
            static fn (EmailWarning $warning): bool => EmailWarning::ERROR === $warning->level,
        ));
    }
}
