<?php

namespace Typefoundry\Letterpress\Rendering;

/**
 * HTML put into the e-mail as it is, not escaped: raw('<b>Hi</b>'), as dangerouslySetInnerHTML of React.
 * Only for HTML the application wrote, never for the data of a user.
 */
final readonly class Raw implements \Stringable
{
    public function __construct(
        public string $html,
    ) {
    }

    public function __toString(): string
    {
        return $this->html;
    }
}
