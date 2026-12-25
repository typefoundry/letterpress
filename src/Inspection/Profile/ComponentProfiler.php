<?php

namespace Typefoundry\Letterpress\Inspection\Profile;

/**
 * Counts and times the components while an e-mail is rendered: called by the compiled <…> tags.
 * The time of a component includes the components inside it, as in the Twig profiler of Symfony.
 *
 * @internal
 */
final class ComponentProfiler
{
    /** @var list<array{0: string, 1: int}> the components being rendered: name, start in nanoseconds */
    private array $stack = [];

    /** @var array<string, array{count: int, duration: int}> */
    private array $components = [];

    public function enter(string $name): void
    {
        // Listed in the order of the first render
        $this->components[$name] ??= ['count' => 0, 'duration' => 0];
        $this->stack[] = [$name, hrtime(true)];
    }

    public function leave(): void
    {
        $entry = array_pop($this->stack);
        if (null === $entry) {
            return;
        }

        [$name, $start] = $entry;
        // A component nested in itself is timed once, by its outer render
        $nested = \in_array($name, array_column($this->stack, 0), true);

        ++$this->components[$name]['count'];
        if (!$nested) {
            $this->components[$name]['duration'] += hrtime(true) - $start;
        }
    }

    /**
     * The components of the e-mail rendered since the previous call; the profiler is empty afterwards.
     *
     * @return array<string, array{count: int, duration: float}> name → count, milliseconds
     */
    public function flush(): array
    {
        $components = array_map(
            static fn (array $component): array => ['count' => $component['count'], 'duration' => $component['duration'] / 1e6],
            $this->components,
        );
        $this->components = [];
        $this->stack = [];

        return $components;
    }
}
