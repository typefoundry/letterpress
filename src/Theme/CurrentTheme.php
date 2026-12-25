<?php

namespace Typefoundry\Letterpress\Theme;

/**
 * The "email_theme" variable of the templates: the theme of the e-mail being rendered.
 *
 * Twig resolves its globals once, so the variable cannot be the Theme itself: it delegates to the current one,
 * {{ email_theme.color('primary') }} and {{ email_theme.containerWidth }} work as on a Theme.
 *
 * @mixin Theme
 *
 * @internal
 */
final class CurrentTheme
{
    public function __construct(
        private readonly Themes $themes,
    ) {
    }

    public function getName(): string
    {
        return $this->themes->currentName();
    }

    public function __get(string $name): mixed
    {
        return $this->themes->current()->$name;
    }

    public function __isset(string $name): bool
    {
        return isset($this->themes->current()->$name);
    }

    /**
     * @param list<mixed> $arguments
     */
    public function __call(string $name, array $arguments): mixed
    {
        return $this->themes->current()->$name(...$arguments);
    }
}
