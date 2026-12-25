<?php

namespace Typefoundry\Letterpress\Inspection\Lint;

/**
 * Something in the e-mail that mail clients show wrong or not at all: found while it is built.
 */
final readonly class EmailWarning
{
    /** The e-mail is broken somewhere: Gmail clips it, Outlook does not show a part */
    public const ERROR = 'error';
    /** It looks wrong in some mail clients */
    public const WARNING = 'warning';
    /** It could be better */
    public const INFO = 'info';

    public function __construct(
        public string $level,
        public string $message,
        /** What to do */
        public string $hint = '',
        /** How many times it is found */
        public int $count = 1,
    ) {
    }

    public function __toString(): string
    {
        return \sprintf(
            '[%s] %s%s%s',
            $this->level,
            $this->message,
            $this->count > 1 ? \sprintf(' (%d times)', $this->count) : '',
            '' !== $this->hint ? '. '.$this->hint : '',
        );
    }
}
