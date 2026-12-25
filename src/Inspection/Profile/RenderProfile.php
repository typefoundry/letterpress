<?php

namespace Typefoundry\Letterpress\Inspection\Profile;

/**
 * How an e-mail was built: the time of each step and of each component. For the preview and the profiler.
 */
final readonly class RenderProfile
{
    public const STEP_TWIG = 'twig';
    public const STEP_BLADE = 'blade';
    public const STEP_CSS = 'css';
    public const STEP_INLINE = 'inline';
    public const STEP_TEXT = 'text';
    public const STEP_MINIFY = 'minify';
    public const STEP_LINT = 'lint';
    /** The built e-mail is taken from the cache (RenderCache): the steps after the template are not made */
    public const STEP_CACHE = 'cache';

    /**
     * @param array<self::STEP_*, float> $steps      milliseconds of each step, in their order
     * @param list<ComponentProfile>     $components in the order of their first render
     */
    public function __construct(
        public string $template,
        public array $steps,
        public array $components,
        /** The name of the theme of the e-mail */
        public string $theme = 'default',
    ) {
    }

    /**
     * Milliseconds of the whole build.
     */
    public function duration(): float
    {
        return array_sum($this->steps);
    }

    /**
     * Of all the components.
     */
    public function componentCount(): int
    {
        return array_sum(array_map(static fn (ComponentProfile $component): int => $component->count, $this->components));
    }
}
