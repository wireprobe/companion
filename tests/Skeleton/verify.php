<?php

use Opis\JsonSchema\Validator;

// Verifies the payloads a skeleton lane captured: conformance with the vendored
// schema, both channels, the member last, no collector disabled, and the
// collectors' work visible. Usage: php tests/Skeleton/verify.php <lane-dir> ...
require __DIR__.'/../../vendor/autoload.php';

$schema = (string) file_get_contents(__DIR__.'/../../contract/src/protocol/companion.schema.json');
$failed = 0;

foreach (array_slice($argv, 1) as $dir) {
    $problems = [];
    $file = "{$dir}/payloads.jsonl";
    $lines = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
    $captured = [];
    foreach ($lines as $line) {
        $entry = json_decode($line);
        $captured[$entry->what] = $entry;
    }

    foreach (['page' => 'boot', 'update' => 'update'] as $what => $phase) {
        $entry = $captured[$what] ?? null;
        if ($entry === null || $entry->status !== 200 || $entry->payload === null) {
            $problems[] = "{$what}: no payload (status ".($entry->status ?? '-').')';

            continue;
        }
        $result = (new Validator)->validate($entry->payload, $schema);
        if (! $result->isValid()) {
            $problems[] = "{$what}: does not conform to the schema";
        }
        $payload = json_decode((string) json_encode($entry->payload), true);
        if ($payload['phase'] !== $phase) {
            $problems[] = "{$what}: phase {$payload['phase']}";
        }
        foreach ($payload['notes'] ?? [] as $note) {
            if ($note['code'] === 'collector_disabled') {
                $problems[] = "{$what}: {$note['reason']}";
            }
        }
        $lane = collect($payload['components'] ?? [])->firstWhere('name', 'lane');
        if ($lane === null || ! isset($lane['timings']['total_ms'], $lane['queries'])) {
            $problems[] = "{$what}: the lane component has no timings or queries";
        }
        if (! collect($payload['queries'] ?? [])->contains(fn ($r) => ($r['withheld'] ?? null) === 'credentials' && $r['table'] === 'sessions')) {
            $problems[] = "{$what}: no withheld sessions row";
        }
        if ($what === 'update') {
            if ($entry->last_key !== '__wireprobe') {
                $problems[] = 'update: __wireprobe is not the last member';
            }
            $email = collect($lane['validation'] ?? [])->firstWhere('key', 'email');
            if (($email['rules'] ?? null) !== ['Email']) {
                $problems[] = 'update: no Email rule recorded for the failed validation';
            }
        }
        if ($what === 'page') {
            $versions = $payload['app'] ?? [];
            echo basename($dir), ': livewire ', $versions['livewire'] ?? '?', ', laravel ', $versions['laravel'] ?? '?', ', php ', $versions['php'] ?? '?', ', companion ', $payload['companion'] ?? '?', PHP_EOL;
        }
    }

    if ($problems === []) {
        echo 'PASS ', basename($dir), PHP_EOL;
    } else {
        $failed++;
        echo 'FAIL ', basename($dir), PHP_EOL, '  - ', implode(PHP_EOL.'  - ', $problems), PHP_EOL;
    }
}

exit($failed > 0 ? 1 : 0);
