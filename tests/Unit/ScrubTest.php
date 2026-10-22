<?php

use Opis\JsonSchema\Validator;
use Wireprobe\Companion\Tests\Tools\Scrub;

/** @return array<string, mixed> */
function scrubFixture(string $name): array
{
    $path = __DIR__.'/../../contract/tests/fixtures/companion/valid/'.$name.'.json';

    return ['meta' => ['channel' => 'document', 'method' => 'GET', 'path' => '/harbor/ships/12', 'route' => 'harbor.ships.show', 'status' => 200, 'payload_bytes' => 1234], 'payload' => json_decode((string) file_get_contents($path), true)];
}

/** @return list<array<string, mixed>> every query row in a payload, components first */
function scrubRows(array $payload): array
{
    $rows = [];
    foreach ($payload['components'] ?? [] as $component) {
        array_push($rows, ...($component['queries'] ?? []));
    }

    return [...$rows, ...($payload['queries'] ?? [])];
}

/** Every value under the named keys, anywhere in the tree. @return list<mixed> */
function scrubPick(mixed $node, array $keys): array
{
    $found = [];
    if (is_array($node)) {
        foreach ($node as $k => $v) {
            if (in_array($k, $keys, true)) {
                $found[] = $v;
            }
            array_push($found, ...scrubPick($v, $keys));
        }
    }

    return $found;
}

it('keeps every count, timing, size, phase, id and withheld kind byte for byte', function (string $name) {
    $in = scrubFixture($name);
    $out = (new Scrub)->capture($in);

    $kept = ['v', 'id', 'phase', 'companion', 'app', 'count', 'distinct', 'time_ms', 'max_ms', 'first_seq', 'duplicates',
        'withheld', 'line', 'timings', 'memory', 'duration_ms', 'parent', 'truncated', 'variants_truncated', 'across_truncated', 'type', 'code',
        'status', 'payload_bytes', 'channel', 'method'];
    expect(scrubPick($out, $kept))->toBe(scrubPick($in, $kept))
        // `components` is a count in an across entry and the component list elsewhere.
        ->and(array_column($out['payload']['request']['queries']['across'] ?? [], 'components'))
        ->toBe(array_column($in['payload']['request']['queries']['across'] ?? [], 'components'))
        ->and(count($out['payload']['components'] ?? []))->toBe(count($in['payload']['components'] ?? []));
})->with(['v3-boot', 'v3-update', 'v4-boot', 'v4-update', 'contract-edges']);

it('keeps the output valid against the vendored schema', function (string $name) {
    $out = (new Scrub)->capture(scrubFixture($name));
    $schema = (string) file_get_contents(__DIR__.'/../../contract/src/protocol/companion.schema.json');

    expect((new Validator)->validate(json_decode((string) json_encode($out['payload'])), $schema)->isValid())->toBeTrue();
})->with(['v3-boot', 'v3-update', 'v4-boot', 'v4-update', 'contract-edges']);

it('leaves no replaced original in the output', function (string $name) {
    $scrub = new Scrub;
    $in = scrubFixture($name);
    $out = $scrub->capture($in);
    $json = json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    expect($scrub->leaks([$out]))->toBe(0);
    // Every table, origin and string binding of the input, searched for directly.
    $originals = array_filter([
        ...scrubPick($in['payload'], ['table', 'file', 'name', 'key']),
        ...array_filter(scrubPick($in['payload'], ['bindings']) ? array_merge(...scrubPick($in['payload'], ['bindings'])) : [], 'is_string'),
        'harbor', 'ships',
    ], fn ($v) => is_string($v) && strlen($v) >= 4 && ! in_array($v, ['livewire', 'Livewire'], true));
    expect($originals)->not->toBeEmpty();
    foreach ($originals as $original) {
        expect(str_contains((string) $json, '"'.$original.'"'))->toBeFalse();
    }
})->with(['v3-boot', 'v3-update', 'v4-boot', 'v4-update']);

it('counts a planted original as a leak, without naming it', function () {
    $scrub = new Scrub;
    $out = $scrub->capture(scrubFixture('v3-boot'));
    $out['payload']['components'][0]['name'] = 'harbor-board';

    expect($scrub->leaks([$out]))->toBeGreaterThan(0);
});

it('maps one identifier to one name across rows, across entries and files', function () {
    $scrub = new Scrub;
    $boot = $scrub->capture(scrubFixture('v3-boot'));
    $update = $scrub->capture(scrubFixture('v3-update'));
    $in = scrubFixture('v3-boot')['payload'];

    // The across block matches rows by sql: equal before, equal after.
    $acrossSql = array_column($boot['payload']['request']['queries']['across'] ?? [], 'sql');
    $rowSql = array_column(scrubRows($boot['payload']), 'sql');
    $inAcross = array_column($in['request']['queries']['across'] ?? [], 'sql');
    expect($inAcross)->not->toBeEmpty();
    foreach ($inAcross as $i => $sql) {
        $matches = count(array_filter(array_column(scrubRows($in), 'sql'), fn ($s) => $s === $sql));
        expect(count(array_filter($rowSql, fn ($s) => $s === $acrossSql[$i])))->toBe($matches);
    }

    // A withheld row's table is the same name in the boot and the update file.
    $tables = fn (array $p) => array_values(array_unique(array_filter(array_column(scrubRows($p), 'table'))));
    expect($tables($boot['payload']))->toContain(...$tables($update['payload']));
});

it('keeps lengths and character classes, keywords, placeholders and quoting', function () {
    $scrub = new Scrub('fixed salt');
    $sql = 'select "ships"."id", count(*) from "ships" where "name" = ? and "flag" in (\'red\', \'\') and "tonnage" > 1200 limit 10 offset $1';
    $out = $scrub->sql($sql, false);

    expect(strlen($out))->toBe(strlen($sql))
        ->and($out)->toStartWith('select "')
        ->and($out)->toContain('count(*) from "', '" = ? and "', "', '')", 'limit 10 offset $1')
        ->and($out)->not->toContain('ships', 'tonnage', "'red'")
        ->and(preg_replace('/[a-z]/', 'a', preg_replace('/\d/', '0', $out)))->toBe(preg_replace('/[a-z]/', 'a', preg_replace('/\d/', '0', $sql)));
    // Same salt, same mapping; another salt, another.
    expect((new Scrub('fixed salt'))->sql($sql, false))->toBe($out)
        ->and((new Scrub('other salt'))->sql($sql, false))->not->toBe($out);
});

it('keeps conventional directories, file suffixes, numeric indices and built-in rules', function () {
    $scrub = new Scrub;
    $path = $scrub->path('resources/views/livewire/harbor/manifest-row.blade.php');
    $name = $scrub->name('App\\Livewire\\Harbor\\ManifestBoard');
    $key = $scrub->key('manifest.2.cargo_code');
    $out = $scrub->payload(['v' => 1, 'id' => 'x', 'phase' => 'update', 'components' => [[
        'id' => 'c1', 'validation' => [['key' => 'email', 'messages' => ['The email field must be a valid email address.'], 'rules' => ['Email', 'App\\Rules\\VatNumber']]],
    ]]]);

    expect($path)->toStartWith('resources/views/livewire/')->toEndWith('.blade.php')->not->toContain('harbor', 'manifest')
        ->and(strlen($path))->toBe(strlen('resources/views/livewire/harbor/manifest-row.blade.php'))
        ->and($name)->toStartWith('App\\Livewire\\')->not->toContain('Harbor')
        ->and($key)->toMatch('/^[a-z]{8}\.2\.[a-z]{5}_[a-z]{4}$/');
    $entry = $out['components'][0]['validation'][0];
    expect($entry['rules'][0])->toBe('Email')
        ->and($entry['rules'][1])->toStartWith('App\\Rules\\')->not->toContain('VatNumber')
        ->and($entry['messages'][0])->not->toContain('email')
        ->and(mb_strlen($entry['messages'][0]))->toBe(mb_strlen('The email field must be a valid email address.'));
});

it('scrubs numbers and strings in bindings by value, and keeps booleans and nulls', function () {
    $scrub = new Scrub;
    $row = ['sql' => 'select * from "t" where "a" = ? and "b" = ? and "c" = ? and "d" = ?', 'count' => 2, 'distinct' => 1, 'time_ms' => 1.0, 'max_ms' => 1.0, 'first_seq' => 1,
        'variants' => [['bindings' => ['alice@example.test', 4021, true, null], 'count' => 2, 'time_ms' => 1.0]]];
    $out = $scrub->payload(['v' => 1, 'id' => 'x', 'phase' => 'boot', 'queries' => [$row, $row]]);
    $bindings = $out['queries'][0]['variants'][0]['bindings'];

    expect($bindings[0])->not->toBe('alice@example.test')->toMatch('/^[a-z]{5}@[a-z]{7}\.[a-z]{4}$/')
        ->and($bindings[1])->toBeInt()->not->toBe(4021)->toBeGreaterThan(999)->toBeLessThan(10000)
        ->and($bindings[2])->toBeTrue()
        ->and($bindings[3])->toBeNull()
        ->and($out['queries'][1]['variants'][0]['bindings'])->toBe($bindings);
});
