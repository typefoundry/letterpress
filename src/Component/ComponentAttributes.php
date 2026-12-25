<?php

namespace Typefoundry\Letterpress\Component;

/**
 * Props that are not properties of the component: HTML attributes of its root tag, <td {{ attributes }}>.
 * Marked safe for the "html" escaping strategy, its values are escaped here.
 *
 * @implements \IteratorAggregate<string, mixed>
 */
final class ComponentAttributes implements \Stringable, \IteratorAggregate, \Countable
{
    /** class and style of the defaults() and of the component are joined, the others are replaced */
    private const JOINED = ['class' => ' ', 'style' => ' '];

    private const NAME_PATTERN = '/^[^\s"\'<>\/=\x00-\x1f]+$/';

    /**
     * @param array<string, mixed> $attributes
     */
    public function __construct(
        private readonly array $attributes = [],
    ) {
    }

    /**
     * Rendered attributes: true is a name without a value, null and false are skipped,
     * arrays and objects that are not Stringable are skipped too.
     */
    public function __toString(): string
    {
        $rendered = [];
        foreach ($this->attributes as $name => $value) {
            $name = (string) $name;
            if (null === $value || false === $value || 1 !== preg_match(self::NAME_PATTERN, $name)) {
                continue;
            }
            if (true === $value) {
                $rendered[] = $name;

                continue;
            }
            if (!\is_scalar($value) && !$value instanceof \Stringable) {
                continue;
            }

            $rendered[] = \sprintf(
                '%s="%s"',
                $name,
                htmlspecialchars((string) $value, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8'),
            );
        }

        return implode(' ', $rendered);
    }

    /**
     * Attributes of the component template that the props can change: {{ attributes.defaults({class: 'button'}) }}.
     *
     * @param array<string, mixed> $defaults
     */
    public function defaults(array $defaults): self
    {
        $attributes = $defaults;
        foreach ($this->attributes as $name => $value) {
            $separator = self::JOINED[$name] ?? null;
            $default = $attributes[$name] ?? null;
            // class="{{ cond ? 'mb-9' : null }}": no class of the template, the classes of the component stay
            if (null !== $separator && (null === $value || false === $value) && null !== $default) {
                continue;
            }
            $attributes[$name] = null !== $separator && \is_scalar($default) && \is_scalar($value)
                ? trim($default.$separator.$value)
                : $value;
        }

        return new self($attributes);
    }

    /**
     * @param callable(mixed): mixed $callback applied to every value
     */
    public function map(callable $callback): self
    {
        return new self(array_map($callback, $this->attributes));
    }

    public function only(string ...$names): self
    {
        return new self(array_intersect_key($this->attributes, array_flip($names)));
    }

    public function without(string ...$names): self
    {
        return new self(array_diff_key($this->attributes, array_flip($names)));
    }

    public function has(string $name): bool
    {
        return \array_key_exists($name, $this->attributes);
    }

    public function get(string $name, mixed $default = null): mixed
    {
        return $this->attributes[$name] ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->attributes;
    }

    /**
     * @return \ArrayIterator<string, mixed>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->attributes);
    }

    public function count(): int
    {
        return \count($this->attributes);
    }
}
