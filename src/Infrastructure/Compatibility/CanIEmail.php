<?php

namespace Typefoundry\Letterpress\Infrastructure\Compatibility;

/**
 * The data of Can I email (https://www.caniemail.com, MIT, © Rémi Parmentier): which mail client supports which
 * feature of HTML and CSS. data/caniemail.json, updated by bin/update-caniemail.php.
 */
final class CanIEmail
{
    /**
     * @var array{
     *     updated: string,
     *     clients: array<string, string>,
     *     features: array<string, array{title: string, url: string, category: string, support?: array<string, string>, notes?: array<string, string>}>
     * }|null
     */
    private ?array $data = null;

    public function __construct(
        private readonly string $file = __DIR__.'/../../../data/caniemail.json',
    ) {
    }

    /**
     * @return array<string, array{title: string, url: string, category: string, support?: array<string, string>, notes?: array<string, string>}> slug → feature
     */
    public function features(): array
    {
        return $this->data()['features'];
    }

    public function has(string $slug): bool
    {
        return isset($this->data()['features'][$slug]);
    }

    /**
     * @return array<string, string> "gmail.android" → "Gmail · Android"
     */
    public function clients(): array
    {
        return $this->data()['clients'];
    }

    /** The date of the data: "2026-09-16" */
    public function updated(): string
    {
        return $this->data()['updated'];
    }

    /**
     * @return array{updated: string, clients: array<string, string>, features: array<string, array{title: string, url: string, category: string, support?: array<string, string>, notes?: array<string, string>}>}
     */
    private function data(): array
    {
        if (null === $this->data) {
            $json = @file_get_contents($this->file);
            if (false === $json) {
                throw new \RuntimeException(\sprintf('The data of Can I email is not found: "%s". Run bin/update-caniemail.php.', $this->file));
            }
            /** @var array{updated: string, clients: array<string, string>, features: array<string, array{title: string, url: string, category: string, support?: array<string, string>, notes?: array<string, string>}>} $data */
            $data = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
            $this->data = $data;
        }

        return $this->data;
    }
}
