<?php

/*
 * Per-request overhead (M6.2 §6): wall-clock and memory with the companion
 * off, collecting and emitting (local), and collecting but refused by the gate
 * outside local. Not in the default run: `scripts/overhead [8.x]`.
 */

use Illuminate\Support\Facades\Gate;
use Wireprobe\Companion\Tests\TestCase;

uses(TestCase::class)->group('overhead');

const OVERHEAD_RUNS = 40;

/** @return array{ms: float, peak: int} medians over the runs */
function measure(Closure $request): array
{
    foreach (range(1, 5) as $i) {
        $request(); // warm up: autoload, compiled views, opcache-less first runs
    }

    $ms = $peaks = [];
    foreach (range(1, OVERHEAD_RUNS) as $i) {
        gc_collect_cycles();
        // The previous request's state is still held until this one starts, so a
        // peak relative to "before" would cancel the steady-state cost out; the
        // absolute peak, compared across configurations, does not.
        memory_reset_peak_usage();
        $t = hrtime(true);
        $request();
        $ms[] = (hrtime(true) - $t) / 1e6;
        $peaks[] = memory_get_peak_usage(false);
    }
    sort($ms);
    sort($peaks);

    return ['ms' => $ms[intdiv(count($ms), 2)], 'peak' => $peaks[intdiv(count($peaks), 2)]];
}

it('measures the companion\'s per-request cost', function () {
    $configurations = [
        'off' => [[], null],
        'local' => [[], 'local'],
        'refused' => [['wireprobe.enabled' => true], 'production'],
    ];
    // One configuration per process: absolute peaks are only comparable across
    // processes that booted the same way (scripts/overhead runs all three).
    $only = getenv('OVERHEAD_CONFIG') ?: 'off';
    $configurations = array_intersect_key($configurations, [$only => true]);
    $scenarios = [
        'page (6 components, 19 queries)' => ['page', 'fixture-fleet', []],
        'update (60+ queries)' => ['update', 'fixture-dock', ['audit']],
        'update (2,000 distinct shapes)' => ['update', 'fixture-overflow', ['manyShapes']],
        'update (1,200 queries, size-capped)' => ['update', 'fixture-overflow', ['bulk']],
    ];

    $results = [];
    foreach ($configurations as $config => [$settings, $env]) {
        $this->bootWith($settings, $env);
        if ($config === 'refused') {
            Gate::define('viewWireprobe', fn ($user = null) => false);
        }

        foreach ($scenarios as $label => [$kind, $component, $calls]) {
            if ($kind === 'page') {
                $results[$label][$config] = measure(function () use ($component) {
                    app('livewire')->flushState();
                    $this->get('/component/'.$component)->assertOk();
                });
            } else {
                app('livewire')->flushState();
                preg_match('#wire:snapshot="([^"]+)"#', (string) $this->get('/component/'.$component)->getContent(), $s);
                $snapshot = html_entity_decode($s[1], ENT_QUOTES);
                $results[$label][$config] = measure(function () use ($snapshot, $calls) {
                    app('livewire')->flushState();
                    updateFromSnapshotRaw($this, $snapshot, $calls);
                });
            }
        }
    }

    @mkdir(__DIR__.'/../../build', 0777, true);
    file_put_contents(__DIR__."/../../build/overhead-{$only}.json", json_encode([
        'php' => PHP_VERSION, 'laravel' => app()->version(), 'results' => $results,
    ], JSON_PRETTY_PRINT));

    expect($results)->not->toBeEmpty();
});
