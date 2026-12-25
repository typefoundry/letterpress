<?php

namespace Typefoundry\Letterpress\Rendering\State;

/**
 * What a box with a gap gives the components right inside it: <Section gap="md">. Each one after the first gets a
 * gap of that height above it (Rendering\Stack), as flex with gap does on the web.
 *
 * @internal
 */
final class StackContext
{
    /** The components of the box rendered so far */
    public int $count = 0;

    /**
     * @param int      $gap       px
     * @param int|null $mobileGap px on phones; null: the one of the desktop
     */
    public function __construct(
        public readonly int $gap,
        public readonly ?int $mobileGap = null,
    ) {
    }
}
