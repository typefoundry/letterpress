<?php

namespace Typefoundry\Letterpress\Theme;

/**
 * The themes of the e-mails by name, and the one the e-mail being rendered uses: <Html theme="dark"> or
 * the $theme argument of EmailRenderer::render(); the default one otherwise.
 *
 * The components, the stylesheets and Tailwind read the theme from here while an e-mail is rendered.
 */
final class Themes
{
    public const DEFAULT = 'default';

    /** @var array<string, Theme> */
    private readonly array $themes;

    private string $current;

    private readonly string $default;

    /**
     * @param array<string, Theme> $themes  name → theme; empty: the default Theme as "default"
     * @param string|null          $default the name of the default theme; null: the first one
     */
    public function __construct(array $themes = [], ?string $default = null)
    {
        $this->themes = [] !== $themes ? $themes : [self::DEFAULT => new Theme()];
        $default ??= array_key_first($this->themes);
        if (!isset($this->themes[$default])) {
            throw new \InvalidArgumentException(\sprintf('The default theme "%s" is not one of the themes: "%s".', $default, implode('", "', array_keys($this->themes))));
        }
        $this->current = $default;
        $this->default = $default;
    }

    /**
     * One theme as the default one, or the themes as they are.
     */
    public static function of(Theme|self $theme): self
    {
        return $theme instanceof self ? $theme : new self([self::DEFAULT => $theme]);
    }

    /**
     * The theme of the e-mail being rendered; the default one outside a render.
     */
    public function current(): Theme
    {
        return $this->themes[$this->current];
    }

    public function currentName(): string
    {
        return $this->current;
    }

    public function get(string $name): Theme
    {
        return $this->themes[$name] ?? throw new \InvalidArgumentException(\sprintf('The e-mail theme "%s" does not exist; the themes: "%s".', $name, implode('", "', $this->names())));
    }

    public function has(string $name): bool
    {
        return isset($this->themes[$name]);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->themes);
    }

    public function getDefaultName(): string
    {
        return $this->default;
    }

    /**
     * Runs the callback with the theme as the current one: null is the default theme.
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     *
     * @internal called by EmailRenderer
     */
    public function with(?string $name, callable $callback): mixed
    {
        $name ??= $this->default;
        $this->get($name);

        $previous = $this->current;
        $this->current = $name;
        try {
            return $callback();
        } finally {
            $this->current = $previous;
        }
    }
}
