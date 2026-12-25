<?php

namespace Typefoundry\Letterpress\Rendering;

/**
 * A string the application wrote, not data: its constructions of the template engine of the e-mail are kept.
 * trusted('{{UnsubscribeUrl}}') as a prop is the link of the mail service; the same string from the data would be neutralized.
 * It is escaped as HTML as any other.
 */
final readonly class Trusted implements \Stringable
{
    public function __construct(
        public string $value,
    ) {
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
