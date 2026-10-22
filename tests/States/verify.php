<?php

use Opis\JsonSchema\Validator;

// Verifies the state captures (M6.3 brief, decision D): every payload conforms to the
// vendored schema, and each one shows the state it exists for. Usage:
// php tests/States/verify.php <captures-dir>
require __DIR__.'/../../vendor/autoload.php';

$dir = $argv[1] ?? '';
$schema = (string) file_get_contents(__DIR__.'/../../contract/src/protocol/companion.schema.json');

/** @return list<array<string, mixed>> every query row: component rows, then request-level rows */
function rows(array $p): array
{
    $rows = [];
    foreach ($p['components'] ?? [] as $c) {
        array_push($rows, ...($c['queries'] ?? []));
    }

    return [...$rows, ...($p['queries'] ?? [])];
}

/** @return list<string> */
function codes(array $p): array
{
    return array_column($p['notes'] ?? [], 'code');
}

function component(array $p, string $name): ?array
{
    foreach ($p['components'] ?? [] as $c) {
        if (($c['name'] ?? null) === $name) {
            return $c;
        }
    }

    return null;
}

$checks = [
    'variants' => function (array $p) {
        $row = collect(rows($p))->first(fn ($r) => str_contains($r['sql'] ?? '', '"state_ships"') && ($r['distinct'] ?? 0) === 26);

        return [
            'a 26-distinct shape' => $row !== null,
            'its variants capped at 20, counts exact' => $row !== null && count($row['variants']) === 20 && ($row['variants_truncated'] ?? false) && $row['count'] === 29,
            'the most executed variant kept' => $row !== null && collect($row['variants'])->contains(fn ($v) => $v['count'] === 4),
            // The render's own lookup shares the shape: 4 runs, 2 values, one of them 3×.
            'a repeated identical query' => collect(rows($p))->contains(fn ($r) => str_contains($r['sql'] ?? '', '"state_settings"') && collect($r['variants'] ?? [])->contains(fn ($v) => $v['count'] === 3)),
        ];
    },
    'variants-update' => fn (array $p) => [
        'phase update' => $p['phase'] === 'update',
        'hydrate, call and render timed' => isset(component($p, 'states.variants')['timings']['hydrate_ms'], component($p, 'states.variants')['timings']['call_ms'], component($p, 'states.variants')['timings']['render_ms']),
    ],
    'across' => function (array $p) {
        $across = $p['request']['queries']['across'] ?? [];

        return [
            'an N+1 across 20 components' => collect($across)->contains(fn ($e) => ($e['components'] ?? 0) === 20 && ($e['distinct'] ?? 0) === 20),
            'a lookup repeated across 20 components' => collect($across)->contains(fn ($e) => ($e['components'] ?? 0) === 20 && ($e['distinct'] ?? 0) === 1 && $e['count'] === 20),
            'children name their parent' => collect($p['components'] ?? [])->where('name', 'states.across-ship')->every(fn ($c) => isset($c['parent'])),
        ];
    },
    'across-capped' => fn (array $p) => [
        'across capped at 20' => count($p['request']['queries']['across'] ?? []) === 20 && ($p['request']['queries']['across_truncated'] ?? false),
    ],
    'withheld' => function (array $p) {
        $rows = collect(rows($p));

        return [
            'a table withheld by application rule' => $rows->contains(fn ($r) => ($r['withheld'] ?? null) === 'app_rule' && $r['table'] === 'state_secrets'),
            'the password column withheld' => $rows->contains(fn ($r) => ($r['withheld'] ?? null) === 'credentials' && ($r['column'] ?? null) === 'password'),
            'the remember-token column withheld' => $rows->contains(fn ($r) => ($r['withheld'] ?? null) === 'credentials' && ($r['column'] ?? null) === 'remember_token'),
            'a framework credential table withheld' => $rows->contains(fn ($r) => ($r['withheld'] ?? null) === 'credentials' && ! isset($r['column'])),
            'the users table still open elsewhere' => $rows->contains(fn ($r) => ! isset($r['withheld']) && str_contains($r['sql'] ?? '', '"users"')),
            'the invalid withheld_tables entry noted' => in_array('withheld_table_invalid', codes($p), true),
        ];
    },
    'fault' => fn (array $p) => [
        'the query collector disabled, with a note' => in_array('collector_disabled', codes($p), true) && rows($p) === [],
        'timings still there' => isset(component($p, 'states.fault')['timings']['total_ms']),
    ],
    'clipped' => function (array $p) {
        $c = component($p, 'states.clipped');

        return [
            'values clipped, noted' => in_array('values_clipped', codes($p), true) && ($c['truncated'] ?? false),
            'a variant whose bindings were cut' => collect($c['queries'] ?? [])->contains(fn ($r) => collect($r['variants'] ?? [])->contains(fn ($v) => $v['truncated'] ?? false)),
        ];
    },
    'many' => fn (array $p) => [
        'components capped at 80, noted' => count($p['components'] ?? []) === 80 && ($p['truncated'] ?? false) && in_array('components_capped', codes($p), true),
    ],
    'rows' => function (array $p) {
        $c = component($p, 'states.rows');

        return ['rows capped at 80 in the component' => $c !== null && count($c['queries'] ?? []) === 80 && ($c['truncated'] ?? false)];
    },
    'quiet' => function (array $p) {
        $c = component($p, 'states.quiet');

        return ['a component with timings and no queries' => $c !== null && isset($c['timings']['total_ms']) && ! isset($c['queries'])];
    },
    'form' => fn (array $p) => ['the form page' => component($p, 'states.form') !== null],
    'form-update' => function (array $p) {
        $c = component($p, 'states.form');
        $validation = collect($c['validation'] ?? []);

        return [
            'validation capped at 40, noted' => $validation->count() === 40 && ($c['truncated'] ?? false) && in_array('validation_capped', codes($p), true),
            'a required_if entry with its rule' => $validation->contains(fn ($v) => $v['key'] === 'cargoCode' && in_array('RequiredIf', $v['rules'] ?? [], true)),
            'dotted keys' => $validation->contains(fn ($v) => str_starts_with($v['key'], 'manifest.line')),
            // A mail-channel notification is also reported as a mail named "mail" (M6.3 unit 1 finding).
            'a job, a mail and a notification' => collect($c['effects'] ?? [])->pluck('type')->unique()->sort()->values()->all() === ['job', 'mail', 'notification'],
        ];
    },
    'staging-variants' => fn (array $p) => ['emitted in staging' => ($p['app']['env'] ?? null) === 'staging'],
    'staging-variants-update' => fn (array $p) => ['emitted in staging on an update' => ($p['app']['env'] ?? null) === 'staging' && $p['phase'] === 'update'],
];

$failed = 0;
foreach ($checks as $label => $check) {
    $file = "{$dir}/{$label}.json";
    $capture = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    $payload = $capture['payload'] ?? null;
    $problems = [];
    if (! is_array($payload) || ($capture['meta']['status'] ?? 0) !== 200) {
        $problems[] = 'no payload (status '.($capture['meta']['status'] ?? '-').')';
    } else {
        if (! (new Validator)->validate(json_decode((string) json_encode($payload)), $schema)->isValid()) {
            $problems[] = 'does not conform to the schema';
        }
        if ($label !== 'fault' && in_array('collector_disabled', codes($payload), true)) {
            $problems[] = 'a collector disabled itself';
        }
        if ($label !== 'withheld' && in_array('withheld_table_invalid', codes($payload), true)) {
            $problems[] = 'the invalid withheld_tables entry leaked onto another page';
        }
        foreach ($check($payload) as $what => $ok) {
            if (! $ok) {
                $problems[] = "missing: {$what}";
            }
        }
    }
    echo ($problems === [] ? 'ok   ' : 'FAIL ').$label.($problems === [] ? '' : ' — '.implode('; ', $problems))."\n";
    $failed += $problems === [] ? 0 : 1;
}
exit($failed === 0 ? 0 : 1);
