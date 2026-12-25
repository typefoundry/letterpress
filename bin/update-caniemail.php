<?php

/*
 * Updates data/caniemail.json from the API of Can I email (https://www.caniemail.com, MIT, © Rémi Parmentier):
 *
 *     php bin/update-caniemail.php [data.json]
 *
 * Only what the compatibility check needs is kept: for each feature of HTML, CSS and the image formats, the support
 * of the latest tested version of each mail client, with its notes.
 */

$source = $argv[1] ?? 'https://www.caniemail.com/api/data.json';
$json = file_get_contents($source);
if (false === $json) {
    fwrite(\STDERR, "Cannot read $source\n");
    exit(1);
}
$data = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);

$families = $data['nicenames']['family'];
$platforms = $data['nicenames']['platform'];

$clients = [];
$features = [];
foreach ($data['data'] as $feature) {
    if (!in_array($feature['category'], ['html', 'css', 'image'], true)) {
        continue;
    }

    $support = [];
    $notes = [];
    foreach ($feature['stats'] as $family => $byPlatform) {
        foreach ($byPlatform as $platform => $versions) {
            $client = $family.'.'.$platform;
            $clients[$client] = trim(($families[$family] ?? $family).' · '.($platforms[$platform] ?? $platform));

            // The latest version tested: "y", "n", "a" (partial), "u" (unknown), with its notes "#1 #2"
            $latest = (string) end($versions);
            $status = $latest[0] ?? 'u';
            $support[$client] = in_array($status, ['y', 'n', 'a'], true) ? $status : 'u';

            preg_match_all('/#(\d+)/', $latest, $numbers);
            $texts = array_values(array_filter(array_map(
                static fn (string $number): string => trim((string) ($feature['notes_by_num'][$number] ?? '')),
                $numbers[1],
            )));
            if ([] !== $texts) {
                $notes[$client] = implode(' ', $texts);
            }
        }
    }

    $features[$feature['slug']] = array_filter([
        'title' => $feature['title'],
        'url' => $feature['url'],
        'category' => $feature['category'],
        'support' => $support,
        'notes' => $notes,
    ], static fn (mixed $value): bool => [] !== $value);
}
ksort($clients);
ksort($features);

$file = dirname(__DIR__).'/data/caniemail.json';
@mkdir(dirname($file));
file_put_contents($file, json_encode([
    'source' => 'https://www.caniemail.com',
    'license' => 'MIT, © 2019 Rémi Parmentier, see data/caniemail.LICENSE',
    'updated' => substr((string) $data['last_update_date'], 0, 10),
    'clients' => $clients,
    'features' => $features,
], \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE)."\n");

printf("%d features, %d clients, updated %s → %s\n", count($features), count($clients), $data['last_update_date'], $file);
