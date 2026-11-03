<?php

use Livewire\Livewire;
use Wireprobe\Companion\Channels\WorkerBoundary;
use Wireprobe\Companion\Collection\RequestState;
use Wireprobe\Companion\Payload\PayloadBuilder;
use Wireprobe\Companion\Tests\Fixtures\NoBeforeCapabilities;

beforeEach(fn () => $this->bootWith(environment: 'local'));

/** @param  array<string, float>  $t */
function phaseSum(array $t): float
{
    return array_sum(array_intersect_key($t, array_flip(['mount_ms', 'hydrate_ms', 'update_ms', 'call_ms', 'render_ms', 'dehydrate_ms'])));
}

describe('a mounted component', function () {
    it('carries mount, render, view and dehydrate, tiling its total', function () {
        $t = componentNamed(bootPayload($this, 'fixture-sleeper'), 'fixture-sleeper')['timings'];

        expect($t)->toHaveKeys(['mount_ms', 'render_ms', 'view_ms', 'dehydrate_ms', 'total_ms'])
            ->not->toHaveKeys(['hydrate_ms', 'update_ms', 'call_ms'])
            ->and($t['view_ms'])->toBeLessThanOrEqual($t['render_ms'])
            ->and(abs($t['total_ms'] - phaseSum($t)))->toBeLessThan(0.005);
    });

    it('starts mount before the component\'s own mount()', function () {
        expect(componentNamed(bootPayload($this, 'fixture-sleeper'), 'fixture-sleeper')['timings']['mount_ms'])
            ->toBeGreaterThanOrEqual(20.0);
    });

    it('measures a retained allocation as a net change, and a freed one as near zero', function () {
        $kept = componentNamed(bootPayload($this, 'fixture-allocator'), 'fixture-allocator')['memory']['net_bytes'];
        $freed = componentNamed(bootPayload($this, 'fixture-allocator', ['keep' => 0]), 'fixture-allocator')['memory']['net_bytes'];

        expect($kept)->toBeGreaterThan(3.5 * (1 << 20))
            ->and(abs($freed))->toBeLessThan(1 << 20);
    });

    it('nests children under the parent that mounted them, inclusively', function () {
        $payload = bootPayload($this, 'fixture-panel');
        $parent = componentNamed($payload, 'fixture-panel');
        $children = array_values(array_filter($payload['components'], fn ($c) => ($c['name'] ?? null) === 'fixture-badge'));

        expect($children)->toHaveCount(2);
        foreach ($children as $child) {
            expect($child['parent'])->toBe($parent['id'])
                ->and(abs($child['timings']['total_ms'] - phaseSum($child['timings'])))->toBeLessThan(0.005)
                ->and($parent['timings']['render_ms'])->toBeGreaterThan($child['timings']['total_ms'])
                ->and($parent['timings']['total_ms'])->toBeGreaterThan($child['timings']['total_ms']);
        }
        expect($parent)->not->toHaveKey('parent')
            ->and(abs($parent['timings']['total_ms'] - phaseSum($parent['timings'])))->toBeLessThan(0.005)
            ->and($parent['memory']['net_bytes'])->toBeGreaterThan(1.5 * (1 << 20));
    });
});

it('never reports the lazy-loading container Livewire dehydrates without mounting', function () {
    $payload = bootPayload($this, 'fixture-deferred');

    expect(collect($payload['components'])->pluck('name')->all())->toBe(['fixture-deferred'])
        ->and(contractErrors($payload))->toBeNull();
});

describe('an update', function () {
    it('carries hydrate, one update phase, the action and render', function () {
        $t = componentNamed(updatePayload($this, 'fixture-editor', ['name' => 'a', 'note' => 'b'], ['save']), 'fixture-editor')['timings'];

        expect($t)->toHaveKeys(['hydrate_ms', 'update_ms', 'call_ms', 'render_ms', 'view_ms', 'dehydrate_ms', 'total_ms'])
            ->not->toHaveKey('mount_ms')
            ->and($t['update_ms'])->toBeGreaterThanOrEqual(10.0)
            ->and($t['call_ms'])->toBeGreaterThanOrEqual(15.0)
            ->and($t['render_ms'])->toBeGreaterThanOrEqual(12.0)
            ->and($t['render_ms'] - $t['view_ms'])->toBeGreaterThanOrEqual(12.0)
            ->and(abs($t['total_ms'] - phaseSum($t)))->toBeLessThan(0.005);
    });

    it('omits the phases that did not happen', function () {
        $updatesOnly = componentNamed(updatePayload($this, 'fixture-editor', ['name' => 'a']), 'fixture-editor')['timings'];
        $nothing = componentNamed(updatePayload($this, 'fixture-editor'), 'fixture-editor')['timings'];

        expect($updatesOnly)->toHaveKey('update_ms')->not->toHaveKey('call_ms')
            ->and($nothing)->not->toHaveKeys(['update_ms', 'call_ms'])->toHaveKey('hydrate_ms');
    });

    it('has no parent for a restored component', function () {
        expect(componentNamed(updatePayload($this, 'fixture-editor'), 'fixture-editor'))->not->toHaveKey('parent');
    });
});

describe('the request', function () {
    it('carries its duration and the process peak', function () {
        $request = bootPayload($this, 'fixture-sleeper')['request'];

        expect($request['duration_ms'])->toBeGreaterThan(0)
            ->and($request['memory']['peak_allocated_bytes'])->toBeGreaterThan(0);
    });
});

describe('the worker boundary', function () {
    it('starts the request\'s state empty and resets the peak where PHP can', function () {
        $state = app(RequestState::class);
        $state->seq = 42;
        $request = webRequest();

        app(WorkerBoundary::class)->handle((object) ['request' => $request]);

        expect(app(RequestState::class))->not->toBe($state)
            ->and($request->attributes->get('wireprobe.worker'))->toBe(function_exists('memory_reset_peak_usage') ? 'reset' : 'no-reset');
    });

    it('omits the peak with a note when the worker cannot reset it', function () {
        $request = webRequest();
        $request->attributes->set('wireprobe.worker', 'no-reset');

        $payload = app(PayloadBuilder::class)->build('boot', $request);

        expect($payload['request'] ?? [])->not->toHaveKey('memory')
            ->and(collect($payload['notes'])->pluck('code'))->toContain('peak_unavailable')
            ->and(contractErrors($payload))->toBeNull();
    });
});

describe('registration', function () {
    it('observes mounts whatever the provider order', function () {
        $this->bootWith(environment: 'local', companionFirst: true);

        expect(componentNamed(bootPayload($this, 'fixture-sleeper'), 'fixture-sleeper')['timings']['mount_ms'])
            ->toBeGreaterThanOrEqual(20.0);
    });

    it('omits only the early-boundary fields when Livewire\before is unavailable, and says so', function () {
        $this->bootWith(environment: 'local', appProviders: [NoBeforeCapabilities::class]);
        $payload = bootPayload($this, 'fixture-allocator');
        $component = componentNamed($payload, 'fixture-allocator');

        expect($component['timings'])->not->toHaveKeys(['mount_ms', 'total_ms'])->toHaveKeys(['render_ms', 'dehydrate_ms'])
            ->and($component)->not->toHaveKey('memory')
            ->and(collect($payload['notes'])->pluck('reason')->implode(' '))->toContain('Livewire\before is not available');
    });
});

describe('the profile oracle', function () {
    it('agrees with Livewire\'s own render, call and hydrate spans', function () {
        $this->bootWith(['app.debug' => true], 'local');
        $spans = [];
        Livewire::listen('profile', function (string $phase, string $id, array $times) use (&$spans) {
            $spans[$id][$phase] = ($times[1] - $times[0]) * 1000;
        });

        $payload = updatePayload($this, 'fixture-editor', ['name' => 'a'], ['save']);
        $component = componentNamed($payload, 'fixture-editor');
        $t = $component['timings'];
        $profile = $spans[$component['id']] ?? [];

        expect($profile)->toHaveKeys(['hydrate', 'render', 'call0'])
            ->and(abs($t['render_ms'] - $profile['render']))->toBeLessThan(1.0)
            ->and(abs($t['call_ms'] - $profile['call0']))->toBeLessThan(1.0)
            ->and(abs(($t['hydrate_ms'] + $t['update_ms']) - $profile['hydrate']))->toBeLessThan(1.5)
            ->and($t['view_ms'])->toBeLessThanOrEqual($t['render_ms']);
    });

    it('produces the same fields with app.debug on and off', function () {
        $fields = function (bool $debug) {
            $this->bootWith(['app.debug' => $debug], 'local');
            $c = componentNamed(updatePayload($this, 'fixture-editor', ['name' => 'a'], ['save']), 'fixture-editor');

            return [array_keys($c['timings']), array_keys($c['memory'] ?? [])];
        };

        expect($fields(true))->toBe($fields(false));
    });
});
