<?php

namespace Typefoundry\Letterpress\Component;

/**
 * <Buton>: no class with #[AsEmailComponent] and no template of that name; with the names it may be a typo of.
 */
final class UnknownComponentException extends \InvalidArgumentException
{
    /**
     * @param list<string> $suggestions the names of components close to it: "Button"
     */
    public function __construct(
        public readonly string $name,
        public readonly string $template,
        public readonly array $suggestions = [],
    ) {
        parent::__construct(\sprintf(
            'Unknown e-mail component <%s>: no class with #[AsEmailComponent] of this name and no template "%s".%s',
            $name,
            $template,
            [] !== $suggestions ? ' Did you mean '.implode(', ', array_map(static fn (string $suggestion): string => '<'.$suggestion.'>', $suggestions)).'?' : '',
        ));
    }

    /**
     * The names close to $name: a letter or two off, or another case.
     *
     * @param iterable<string> $names
     *
     * @return list<string> the closest first, three at most
     */
    public static function suggest(string $name, iterable $names): array
    {
        $distances = [];
        foreach ($names as $candidate) {
            $distance = levenshtein(strtolower($name), strtolower($candidate));
            if ($distance <= max(2, intdiv(\strlen($name), 3))) {
                $distances[$candidate] = $distance;
            }
        }
        asort($distances);

        return \array_slice(array_keys($distances), 0, 3);
    }
}
