<?php

namespace Typefoundry\Letterpress\Syntax;

/**
 * The names SubstitutionAnalysis finds while it reads the constructions.
 *
 * @internal
 */
final class SubstitutionCollector
{
    /** @var array<string, true> */
    public array $printed = [];
    /** @var array<string, true> */
    public array $mentioned = [];
    /** @var array<string, true> names in a condition: their absence is taken care of */
    public array $guarded = [];
    /** @var list<string> */
    public array $problems = [];

    public function print(string $name): void
    {
        $this->printed[$name] = true;
        $this->mentioned[$name] = true;
    }

    public function mention(string $name, bool $guard = false): void
    {
        $this->mentioned[$name] = true;
        if ($guard) {
            $this->guarded[$name] = true;
        }
    }
}
