<?php

namespace Typefoundry\Letterpress\Css;

/**
 * The stylesheets one e-mail adds for itself: <Stylesheet href="css/welcome.css" />. They apply to that e-mail only,
 * as the CSS of the theme applies to all: inlined (StylesheetsCssProvider), and their classes are the props of the
 * boxes (CssClassProps). Emptied before each e-mail.
 */
final class Stylesheets
{
    /** @var array<string, string> href → CSS */
    private array $css = [];

    /**
     * @param (\Closure(string): string)|null $loader href → the CSS; throws when there is none
     */
    public function __construct(
        private readonly ?\Closure $loader = null,
    ) {
    }

    /**
     * The stylesheet of the e-mail being built; twice the same, once.
     *
     * @throws \RuntimeException when it cannot be read
     */
    public function add(string $href): void
    {
        if (isset($this->css[$href])) {
            return;
        }
        if (null === $this->loader) {
            throw new \RuntimeException(\sprintf('<Stylesheet href="%s">: no loader of the stylesheets', $href));
        }
        $this->css[$href] = ($this->loader)($href);
    }

    /**
     * A stylesheet given as CSS: the one of the theme of the e-mail.
     */
    public function addCss(string $key, string $css): void
    {
        $this->css[$key] = $css;
    }

    public function reset(): void
    {
        $this->css = [];
    }

    /**
     * Their CSS, in the order they were added.
     */
    public function css(): string
    {
        return implode("\n", $this->css);
    }

    /**
     * Of what they are: in the key of the cache of the built e-mails.
     */
    public function version(): string
    {
        return [] === $this->css ? '' : hash('xxh128', serialize($this->css));
    }
}
