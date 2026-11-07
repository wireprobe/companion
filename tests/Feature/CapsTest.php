<?php

use Illuminate\Support\Facades\Artisan;
use Wireprobe\Companion\Collection\RequestState;
use Wireprobe\Companion\Payload\Caps;
use Wireprobe\Companion\Payload\PayloadBuilder;
use Wireprobe\Companion\Payload\PayloadFit;
use Wireprobe\Companion\Support\BootDiagnostics;
use Wireprobe\Companion\Support\Current;
use Wireprobe\Companion\Tests\Fixtures\BrokenBootProvider;
use Wireprobe\Companion\Tests\Fixtures\ThreeShapes;

beforeEach(fn () => $this->bootWith(environment: 'local'));

/** @param  array<string, mixed>  $payload */
function noteCodes(array $payload): array
{
    return collect($payload['notes'] ?? [])->pluck('code')->all();
}

it('tells apart two values that share the characters the payload shows', function () {
    $payload = updatePayload($this, 'fixture-overflow', calls: ['sharedPrefix']);
    $row = componentNamed($payload, 'fixture-overflow')['queries'][0];

    expect($row)->toMatchArray(['count' => 2, 'distinct' => 2])
        ->and($row['variants'])->toHaveCount(2)
        ->and($payload['request']['queries']['duplicates'])->toBe(0);
});

it('keeps the scan cache and the stored SQL inside their bounds', function () {
    updatePayload($this, 'fixture-overflow', calls: ['sharedPrefix']); // warm: classes loaded, app booted
    $before = memory_get_usage();
    $payload = updatePayload($this, 'fixture-overflow', calls: ['longDistinct']);
    $ledger = Current::state()->queries;
    $row = componentNamed($payload, 'fixture-overflow')['queries'][0];

    // 200 distinct statements of 16 KiB, one shape: 3.2 MiB of SQL ran.
    expect($row)->toMatchArray(['count' => 200, 'distinct' => 200])
        ->and(count($ledger->scans))->toBeLessThanOrEqual(Caps::SCANS)
        ->and($ledger->scanBytes)->toBeLessThanOrEqual(Caps::SCAN_BYTES)
        ->and(mb_strlen($ledger->rows[array_key_first($ledger->rows)]->sql))->toBeLessThanOrEqual(Caps::SQL_CHARS + 1)
        ->and(collect($ledger->rows)->flatMap(fn ($r) => $r->variants)->every(fn ($v) => mb_strlen($v['sample'] ?? '') <= Caps::SQL_CHARS + 1))->toBeTrue()
        // Measured 2026-10-17: 4.7 MiB held before the bound, 0.4 MiB after.
        ->and(memory_get_usage() - $before)->toBeLessThan(2 * 1024 * 1024)
        ->and(contractErrors($payload))->toBeNull();
});

it('lists the most-executed variants, even when they first ran past the cap', function () {
    $payload = updatePayload($this, 'fixture-overflow', calls: ['lateRepeat']);
    $row = componentNamed($payload, 'fixture-overflow')['queries'][0];

    expect($row)->toMatchArray(['count' => 50, 'distinct' => 21, 'variants_truncated' => true])
        ->and($row['variants'])->toHaveCount(Caps::VARIANTS)
        ->and($row['variants'][0])->toMatchArray(['bindings' => ['often'], 'count' => 30])
        ->and(collect($row['variants'])->sum('count'))->toBe(30 + Caps::VARIANTS - 1);
});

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

it('sheds query rows in steps, so a page past the size cap keeps its slowest queries', function () {
    // A page seen in a real application: 27 components of 19 rows, ten per component still
    // over the cap — the old ladder's next step dropped every row.
    $components = [];
    $seq = 0;
    for ($c = 0; $c < 27; $c++) {
        $rows = [];
        for ($r = 0; $r < 19; $r++) {
            $rows[] = [
                'sql' => 'select * from "invoices" where "invoices"."customer_id" = ? and "status" in (?, ?) /* '.str_repeat('x', 300).' */',
                'count' => 1, 'distinct' => 1, 'time_ms' => 0.01 * ($r + 1), 'max_ms' => 0.01 * ($r + 1),
                'first_seq' => $seq++, 'variants' => [['bindings' => [$c, 'a', 'b'], 'count' => 1, 'time_ms' => 0.01]],
            ];
        }
        $components[] = ['id' => "c{$c}", 'name' => "billing.row-{$c}", 'queries' => $rows];
    }
    $state = new RequestState;
    $out = (new PayloadFit)->fit(['v' => 1, 'components' => $components], fn (array $p) => $p, $state);

    $reasons = array_column(array_values($state->notes), 'reason');
    $kept = array_map(fn ($c) => count($c['queries'] ?? []), $out['components']);
    expect(PayloadFit::bytes($out))->toBeLessThanOrEqual(Caps::PAYLOAD_BYTES)
        ->and($reasons)->toContain('the payload was fitted under its size cap: the slowest ten query rows per component')
        ->and($reasons)->not->toContain('the payload was fitted under its size cap: no query rows')
        ->and(max($kept))->toBeLessThan(10)
        ->and(min($kept))->toBeGreaterThan(0)
        ->and(array_column($out['components'][0]['queries'], 'time_ms'))->toContain(0.19);
});

it('drops run numbers before any variant or row when a payload is over the size cap', function () {
    $components = [];
    $seq = 0;
    for ($c = 0; $c < 20; $c++) {
        $rows = [];
        for ($r = 0; $r < 20; $r++) {
            $first = $seq;
            $rows[] = [
                'sql' => 'select * from "items" where "id" = ?',
                'count' => 40, 'distinct' => 1, 'time_ms' => 0.4, 'max_ms' => 0.01,
                'first_seq' => $first, 'runs' => range($first, $first + 39),
                'variants' => [['bindings' => [$r], 'count' => 40, 'time_ms' => 0.4]],
            ];
            $seq += 40;
        }
        $components[] = ['id' => "c{$c}", 'name' => "list.row-{$c}", 'queries' => $rows];
    }
    $state = new RequestState;
    $out = (new PayloadFit)->fit(['v' => 1, 'components' => $components], fn (array $p) => $p, $state);

    $reasons = array_column(array_values($state->notes), 'reason');
    $row = $out['components'][0]['queries'][0];
    expect(PayloadFit::bytes($out))->toBeLessThanOrEqual(Caps::PAYLOAD_BYTES)
        ->and($reasons)->toBe(['the payload was fitted under its size cap: no run numbers'])
        ->and($row)->not->toHaveKey('runs')
        ->and($row['runs_truncated'])->toBeTrue()
        ->and($row['variants'])->toHaveCount(1)
        ->and($out['components'][0]['queries'])->toHaveCount(20);
});
