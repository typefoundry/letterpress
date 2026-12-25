<?php

namespace Typefoundry\Letterpress\Inspection\Compatibility;

use Typefoundry\Letterpress\Infrastructure\Compatibility\CanIEmail;

/**
 * Checks a built e-mail against Can I email: each feature it uses that some of the chosen mail clients do not
 * support, or support in part, with the share of the clients that support it, as the compatibility check of
 * React Email.
 *
 *     $issues = (new CompatibilityChecker())->check($rendered->html);
 *
 * The support is of the latest version of each client that Can I email tested.
 */
final class CompatibilityChecker
{
    /** The mail clients checked by default: the most used ones, and Mail.ru */
    public const DEFAULT_CLIENTS = ['apple-mail', 'gmail', 'outlook', 'yahoo', 'samsung-email', 'thunderbird', 'mail-ru'];

    private readonly FeatureDetector $detector;

    /**
     * @param list<string> $clients families ("gmail") or clients ("gmail.android") of Can I email
     */
    public function __construct(
        private readonly CanIEmail $data = new CanIEmail(),
        private readonly array $clients = self::DEFAULT_CLIENTS,
    ) {
        $this->detector = new FeatureDetector($data);
    }

    /**
     * @return list<CompatibilityIssue> the least supported first
     */
    public function check(string $html): array
    {
        $features = $this->data->features();
        $names = $this->data->clients();

        $issues = [];
        foreach ($this->detector->detect($html) as $slug => ['count' => $count, 'where' => $where]) {
            $feature = $features[$slug];
            $supported = 0;
            $unsupported = [];
            $partial = [];
            foreach ($feature['support'] ?? [] as $client => $status) {
                if ('u' === $status || !$this->isChecked($client)) {
                    continue;
                }
                match ($status) {
                    'y' => ++$supported,
                    'n' => $unsupported[] = $names[$client] ?? $client,
                    default => $partial[$names[$client] ?? $client] = $feature['notes'][$client] ?? '',
                };
            }
            if ([] === $unsupported && [] === $partial) {
                continue;
            }

            $known = $supported + \count($unsupported) + \count($partial);
            $issues[] = new CompatibilityIssue(
                $slug,
                $feature['title'],
                $feature['url'],
                $feature['category'],
                (int) round(($supported + \count($partial) / 2) / $known * 100),
                $unsupported,
                $partial,
                $count,
                $where,
            );
        }

        usort($issues, static fn (CompatibilityIssue $a, CompatibilityIssue $b): int => [$a->support, $a->title] <=> [$b->support, $b->title]);

        return $issues;
    }

    /**
     * @return array<string, string> the clients checked: "gmail.android" → "Gmail · Android"
     */
    public function clients(): array
    {
        return array_filter($this->data->clients(), $this->isChecked(...), \ARRAY_FILTER_USE_KEY);
    }

    public function getData(): CanIEmail
    {
        return $this->data;
    }

    private function isChecked(string $client): bool
    {
        return \in_array($client, $this->clients, true) || \in_array(strstr($client, '.', true), $this->clients, true);
    }
}
