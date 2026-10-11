<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Wireprobe\Companion\Tests\Fixtures\FlakyCollectorProvider;
use Wireprobe\Companion\Tests\Fixtures\FlakyCredentialTables;

afterEach(fn () => FlakyCredentialTables::$failures = 0);

it('disables only the collector that threw, says so, and recovers on the next request', function () {
    $this->bootWith(environment: 'local', appProviders: [FlakyCollectorProvider::class]);
    FlakyCredentialTables::$failures = 1;

    $first = bootPayload($this, 'fixture-fleet');
    $fleet = componentNamed($first, 'fixture-fleet');
    expect($fleet)->not->toHaveKey('queries')->toHaveKey('timings')
        ->and($first['request'])->not->toHaveKey('queries')
        ->and(collect($first['notes'])->pluck('reason')->implode(' '))->toContain('queries collector disabled itself')
        ->and(contractErrors($first))->toBeNull();

    // The next request on the same application: the collector works, and no note survives.
    $second = bootPayload($this, 'fixture-fleet');
    expect(componentNamed($second, 'fixture-fleet'))->toHaveKey('queries')
        ->and(collect($second['notes'] ?? [])->pluck('code'))->not->toContain('collector_disabled');
});

it('leaves out of channel B what runs after the response is built', function () {
    $this->bootWith(environment: 'local');
    $html = (string) $this->get('/terminating')->assertOk()->getContent();

    expect(json_encode(documentPayload($html)))->not->toContain('after the response');
});

it('leaves a persistent-middleware query at request level on an update', function () {
    $this->bootWith(environment: 'local');
    Gate::define('viewFixture', function ($user = null) {
        DB::table('settings')->where('key', 'gate-check')->exists();

        return true;
    });

    app('livewire')->flushState();
    preg_match('#wire:snapshot="([^"]+)"#', (string) $this->get('/guarded/fixture-dock')->assertOk()->getContent(), $s);
    $payload = updateFromSnapshot($this, html_entity_decode($s[1], ENT_QUOTES))['__wireprobe'];

    $gate = fn (array $rows) => collect($rows)->filter(fn ($r) => in_array('gate-check', collect($r['variants'] ?? [])->flatMap(fn ($v) => $v['bindings'])->all(), true));
    expect($gate($payload['queries'] ?? []))->toHaveCount(1)
        ->and($gate(componentNamed($payload, 'fixture-dock')['queries'] ?? []))->toHaveCount(0)
        // …and the restoration query is still the component's (in hydrate, or where first used when lazy).
        ->and(collect(componentNamed($payload, 'fixture-dock')['queries'])->firstWhere('phase', restoresModelsLazily() ? 'render' : 'hydrate'))->not->toBeNull();
});
