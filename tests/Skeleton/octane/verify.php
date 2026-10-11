<?php

use Opis\JsonSchema\Validator;

// Verifies an Octane lane's sequence (M6.2 §8): the peak reset (decision E), the
// two-request leak test (ADR-0011 §6), the gate asked per request, one
// registration per worker, no worker entry script as an origin, conformance.
// Usage: php tests/Skeleton/octane/verify.php <lane-dir> reset|no-reset
require __DIR__.'/../../../vendor/autoload.php';

[$dir, $mode] = [$argv[1], $argv[2]];
$schema = (string) file_get_contents(__DIR__.'/../../../contract/src/protocol/companion.schema.json');
$steps = array_map(fn ($l) => json_decode($l, true), file("{$dir}/octane.jsonl", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
$problems = [];
$valid = fn ($p) => (new Validator)->validate(json_decode((string) json_encode($p)), $schema)->isValid();
$codes = fn ($p) => array_column($p['notes'] ?? [], 'code');
$peak = fn ($p) => $p['request']['memory']['peak_allocated_bytes'] ?? null;
$mib64 = 64 << 20;

[$first, $second, $refused, $again, $update, $state] = array_pad($steps, 6, null);

foreach (['first' => $first, 'second' => $second, 'again' => $again, 'update' => $update] as $name => $step) {
    if (($step['payload'] ?? null) === null) {
        $problems[] = "{$name}: no payload (status ".($step['status'] ?? '-').')';
    } elseif (! $valid($step['payload'])) {
        $problems[] = "{$name}: does not conform to the schema";
    }
}

if (! in_array('collector_disabled', $codes($first['payload'] ?? []), true)) {
    $problems[] = 'first: the injected fault left no collector_disabled note';
}
if (in_array('collector_disabled', $codes($second['payload'] ?? []), true)) {
    $problems[] = 'second: the first request\'s disablement leaked into the next one';
}
if (empty(array_filter($second['payload']['components'] ?? [], fn ($c) => ! empty($c['queries'])))) {
    $problems[] = 'second: the query collector did not recover';
}

if ($mode === 'reset') {
    if (($peak($first['payload'] ?? []) ?? 0) < $mib64) {
        $problems[] = 'first: the peak does not include its 64 MiB';
    }
    if (($peak($second['payload'] ?? []) ?? PHP_INT_MAX) >= $mib64) {
        $problems[] = 'second: the peak was not reset at the request boundary ('.$peak($second['payload'] ?? []).')';
    }
} else {
    foreach (['first' => $first, 'second' => $second] as $name => $step) {
        if ($peak($step['payload'] ?? []) !== null || ! in_array('peak_unavailable', $codes($step['payload'] ?? []), true)) {
            $problems[] = "{$name}: the peak is not omitted with a peak_unavailable note";
        }
    }
}

if (($refused['payload'] ?? null) !== null) {
    $problems[] = 'refused: a request the gate refuses received a payload';
}
if (($update['last_key'] ?? null) !== '__wireprobe') {
    $problems[] = 'update: __wireprobe is not the last member';
}
if (($state['state']['document_channel'] ?? 0) !== 1 || ($state['state']['checkpoint'] ?? 0) !== 1) {
    $problems[] = 'state: registered '.json_encode($state['state'] ?? null).' — expected exactly once per worker';
}

$origins = [];
array_walk_recursive($steps, function ($value, $key) use (&$origins) {
    if ($key === 'file') {
        $origins[] = $value;
    }
});
foreach ($origins as $file) {
    if (preg_match('#(^public/|frankenphp-worker|octane)#', $file)) {
        $problems[] = "origin names the worker's entry: {$file}";
    }
}

$versions = $second['payload']['app'] ?? [];
echo basename($dir), ': livewire ', $versions['livewire'] ?? '?', ', laravel ', $versions['laravel'] ?? '?', ', php ', $versions['php'] ?? '?', PHP_EOL;
echo $problems === [] ? 'PASS '.basename($dir).PHP_EOL : 'FAIL '.basename($dir).PHP_EOL.'  - '.implode(PHP_EOL.'  - ', array_unique($problems)).PHP_EOL;
exit($problems === [] ? 0 : 1);
