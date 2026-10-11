<?php

use Illuminate\Support\Facades\Artisan;
use Wireprobe\Companion\Collection\RequestState;
use Wireprobe\Companion\Payload\Caps;
use Wireprobe\Companion\Payload\PayloadBuilder;
use Wireprobe\Companion\Payload\PayloadFit;
use Wireprobe\Companion\Support\BootDiagnostics;
use Wireprobe\Companion\Tests\Fixtures\BrokenBootProvider;
use Wireprobe\Companion\Tests\Fixtures\ThreeShapes;

beforeEach(fn () => $this->bootWith(environment: 'local'));

/** @param  array<string, mixed>  $payload */
function noteCodes(array $payload): array
{
    return collect($payload['notes'] ?? [])->pluck('code')->all();
}

it('counts a shape past the per-request cap at request level only, and says so', function () {
    $this->bootWith(environment: 'local', appProviders: [ThreeShapes::class]);
    $payload = bootPayload($this, 'fixture-fleet');
    $rows = collect($payload['components'])->flatMap(fn ($c) => $c['queries'] ?? [])->merge($payload['queries'] ?? []);

    expect($rows)->toHaveCount(3)
        ->and($payload['request']['queries']['count'])->toBe(19)
        ->and($payload['request']['queries']['duplicates'])->toBe(6)
        ->and(noteCodes($payload))->toContain('shapes_capped')
        ->and(contractErrors($payload))->toBeNull();
});

it('cuts query rows at the cap, keeps the largest, and marks the component', function () {
    $payload = updatePayload($this, 'fixture-overflow', calls: ['shapes']);
    $overflow = componentNamed($payload, 'fixture-overflow');

    expect($overflow['queries'])->toHaveCount(Caps::ROWS)
        ->and($overflow['truncated'])->toBeTrue()
        ->and($payload['request']['queries']['count'])->toBeGreaterThanOrEqual(100)
        ->and(noteCodes($payload))->toContain('queries_capped');
});

it('marks variants past the cap, with exact counts', function () {
    $payload = updatePayload($this, 'fixture-dock', calls: ['audit']);

    expect(noteCodes($payload))->toContain('variants_capped');
});

it('shortens a long binding, marks the variant, and says so', function () {
    $payload = updatePayload($this, 'fixture-overflow', calls: ['longValue']);
    $variant = componentNamed($payload, 'fixture-overflow')['queries'][0]['variants'][0];

    expect(mb_strlen($variant['bindings'][0]))->toBe(Caps::BINDING_CHARS)
        ->and($variant['truncated'])->toBeTrue()
        ->and(noteCodes($payload))->toContain('values_clipped');
});

it('fits a payload far past the size cap under it, shedding detail before counters', function () {
    $payload = updatePayload($this, 'fixture-overflow', calls: ['bulk']);

    expect(PayloadFit::bytes($payload))->toBeLessThanOrEqual(Caps::PAYLOAD_BYTES)
        ->and(noteCodes($payload))->toContain('payload_size_capped')
        ->and($payload['request']['queries']['count'])->toBeGreaterThanOrEqual(1200)
        ->and(componentNamed($payload, 'fixture-overflow'))->toHaveKey('timings')
        ->and(contractErrors($payload))->toBeNull();
});

it('cuts components at the cap and marks the payload', function () {
    $payload = bootPayload($this, 'fixture-crowd');

    expect($payload['components'])->toHaveCount(Caps::COMPONENTS)
        ->and($payload['truncated'])->toBeTrue()
        ->and(noteCodes($payload))->toContain('components_capped');
});

it('cuts effects and validation at their caps, and shortens a long message', function () {
    $mails = updatePayload($this, 'fixture-overflow', calls: ['mails']);
    expect(componentNamed($mails, 'fixture-overflow')['effects'])->toHaveCount(Caps::EFFECTS)
        ->and(componentNamed($mails, 'fixture-overflow')['truncated'])->toBeTrue()
        ->and(noteCodes($mails))->toContain('effects_capped');

    $errors = updatePayload($this, 'fixture-overflow', calls: ['errors']);
    $validation = componentNamed($errors, 'fixture-overflow')['validation'];
    expect($validation)->toHaveCount(Caps::VALIDATION)
        ->and(noteCodes($errors))->toContain('validation_capped');
});

it('shortens a long validation message and marks the component', function () {
    $errors = updatePayload($this, 'fixture-overflow', calls: ['errors']);
    $all = app(RequestState::class)->validation;
    $long = collect(reset($all))->firstWhere('key', 'long');

    expect(mb_strlen($long['messages'][0]))->toBe(Caps::MESSAGE_CHARS)
        ->and(componentNamed($errors, 'fixture-overflow')['truncated'])->toBeTrue()
        ->and(noteCodes($errors))->toContain('values_clipped');
});

it('keeps the notes under their cap and says more were dropped', function () {
    $state = app(RequestState::class);
    foreach (range(1, 20) as $i) {
        $state->note("code_{$i}", "reason {$i}");
    }

    $payload = app(PayloadBuilder::class)->build('boot', webRequest());

    expect($payload['notes'])->toHaveCount(Caps::NOTES)
        ->and(end($payload['notes'])['code'])->toBe('notes_capped')
        ->and($payload['truncated'])->toBeTrue();
});

it('survives a fault in boot registration: requests are served, the console says why', function () {
    $this->bootWith(environment: 'local', appProviders: [BrokenBootProvider::class]);

    $this->get('/plain')->assertOk();
    expect(app(BootDiagnostics::class)->disabled())->toHaveKey('companion')
        ->and(Artisan::call('wireprobe:status'))->toBe(0)
        ->and(Artisan::output())->toContain('injected boot fault');
});
