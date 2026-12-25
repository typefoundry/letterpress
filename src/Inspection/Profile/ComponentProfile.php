<?php

namespace Typefoundry\Letterpress\Inspection\Profile;

/**
 * One component of a rendered e-mail: how many tags of it the e-mail has and how long they took.
 */
final readonly class ComponentProfile
{
    /**
     * @param class-string|null $class    null: an anonymous component, the template only
     * @param float             $duration milliseconds of all its renders: mount(), its template and the components inside it
     */
    public function __construct(
        public string $name,
        public string $template,
        public ?string $class,
        public bool $builtin,
        public int $count,
        public float $duration,
    ) {
    }
}
