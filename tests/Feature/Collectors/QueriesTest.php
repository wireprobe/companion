<?php

use Wireprobe\Companion\Collection\RequestState;
use Wireprobe\Companion\Payload\Caps;
use Wireprobe\Companion\Tests\Fixtures\TwoBacktraces;

beforeEach(fn () => $this->bootWith(environment: 'local'));

/**
 * @param  list<array<string, mixed>>  $rows
 * @return array<string, mixed>
 */
function rowLike(array $rows, string $fragment): array
{
    foreach ($rows as $row) {
        if (str_contains($row['sql'] ?? ($row['table'] ?? ''), $fragment)) {
            return $row;
        }
    }

    throw new RuntimeException("no query row like {$fragment}");
}

describe('a page — rows, attribution and the rollup', function () {
    it('builds two-level rows, attributed exclusively', function () {
        $payload = bootPayload($this, 'fixture-fleet');
        $fleet = componentNamed($payload, 'fixture-fleet');

        $repeated = rowLike($fleet['queries'], '"settings"');
        expect($repeated)->toMatchArray(['count' => 3, 'distinct' => 1, 'phase' => 'mount'])
            ->and($repeated['variants'])->toHaveCount(1)
            ->and($repeated['variants'][0])->toMatchArray(['bindings' => ['locale'], 'count' => 3]);

        $lazy = rowLike($fleet['queries'], '"crews"');
        expect($lazy)->toMatchArray(['count' => 5, 'distinct' => 5, 'phase' => 'render'])
            ->and($lazy['variants'])->toHaveCount(5);

        // Exclusive: the children's lookups are theirs, not the parent's.
        expect(collect($fleet['queries'])->pluck('sql')->implode(' '))->not->toContain('"ships" where "ships"."id"');
        foreach (array_filter($payload['components'], fn ($c) => $c['name'] === 'fixture-ship-card') as $card) {
            expect(rowLike($card['queries'], '"ships"'))->toMatchArray(['count' => 1, 'distinct' => 1, 'phase' => 'mount']);
        }
        expect(contractErrors($payload))->toBeNull();
    });

    it('rolls a shape that ran in several components up into across, with no values', function () {
        $queries = bootPayload($this, 'fixture-fleet')['request']['queries'];

        $find = rowLike($queries['across'], '"ships" where "ships"."id"');
        // One shape: the parent's 3 identical locale lookups and the 5 children's theme lookup.
        $settings = rowLike($queries['across'], '"settings"');
        expect($find)->toMatchArray(['count' => 5, 'distinct' => 5, 'components' => 5])
            ->and($settings)->toMatchArray(['count' => 8, 'distinct' => 2, 'components' => 6])
            ->and(json_encode($queries['across']))->not->toContain('bindings')->not->toContain('sample')
            ->and(collect($queries['across'])->pluck('sql')->implode(' '))->not->toContain('order by');
    });

    it('counts every query and the identical repeats, request-wide', function () {
        $queries = bootPayload($this, 'fixture-fleet')['request']['queries'];

        // 3 locale + 1 render + 5 lazy crews + 5 card lookups + 5 theme lookups.
        expect($queries['count'])->toBe(19)
            ->and($queries['duplicates'])->toBe(2 + 4);
    });

    it('keeps execution order in first_seq', function () {
        $fleet = componentNamed(bootPayload($this, 'fixture-fleet'), 'fixture-fleet');

        expect(rowLike($fleet['queries'], '"settings"')['first_seq'])
            ->toBeLessThan(rowLike($fleet['queries'], 'order by')['first_seq'])
            ->and(rowLike($fleet['queries'], 'order by')['first_seq'])
            ->toBeLessThan(rowLike($fleet['queries'], '"crews"')['first_seq']);
    });
});

describe('run numbers — every execution of a repeated row', function () {
    it('lists each run of a repeated row in order, the first being first_seq; a single run lists none', function () {
        $payload = bootPayload($this, 'fixture-fleet');
        $fleet = componentNamed($payload, 'fixture-fleet');

        $settings = rowLike($fleet['queries'], '"settings"');
        $crews = rowLike($fleet['queries'], '"crews"');
        expect($settings['runs'])->toHaveCount(3)
            ->and($settings['runs'][0])->toBe($settings['first_seq'])
            ->and($crews['runs'])->toHaveCount(5)
            ->and($crews['runs'][0])->toBe($crews['first_seq']);
        foreach ([$settings['runs'], $crews['runs']] as $runs) {
            $sorted = $runs;
            sort($sorted);
            expect($runs)->toBe($sorted)->and(array_unique($runs))->toHaveCount(count($runs));
        }
        // Two rows never claim the same execution.
        expect(array_intersect($settings['runs'], $crews['runs']))->toBe([]);

        $single = rowLike($fleet['queries'], 'order by');
        expect($single['count'])->toBe(1)
            ->and($single)->not->toHaveKey('runs')
            ->and($single)->not->toHaveKey('runs_truncated');
        expect(contractErrors($payload))->toBeNull();
    });

    it('caps the run numbers and marks the list, the count staying exact', function () {
        $dock = componentNamed(updatePayload($this, 'fixture-dock', calls: ['audit']), 'fixture-dock');

        $fifty = rowLike($dock['queries'], 'exists(select');
        expect($fifty['count'])->toBe(50)
            ->and($fifty['runs'])->toHaveCount(Caps::RUNS)
            ->and($fifty['runs'][0])->toBe($fifty['first_seq'])
            ->and($fifty['runs_truncated'])->toBeTrue();
    });
});

describe('an update — phases, grouping and caps', function () {
    it('attributes the restoration query to its component, in hydrate — or where first used, when lazy', function () {
        $dock = componentNamed(updatePayload($this, 'fixture-dock'), 'fixture-dock');

        // The template reads $ship->name, so a lazily restored model is loaded in render.
        expect(rowLike($dock['queries'], '"ships" where "ships"."id"'))
            ->toMatchArray(['phase' => restoresModelsLazily() ? 'render' : 'hydrate', 'count' => 1]);
    });

    it('names the update phase for an updated* hook', function () {
        $dock = componentNamed(updatePayload($this, 'fixture-dock', ['filter' => 'crew']), 'fixture-dock');

        expect(rowLike($dock['queries'], '"crews" where "name" like'))->toMatchArray(['phase' => 'update']);
    });

    it('groups an N+1, inlined strings and fifty values, each the way it should', function () {
        $dock = componentNamed(updatePayload($this, 'fixture-dock', calls: ['audit']), 'fixture-dock');

        $relation = rowLike($dock['queries'], 'count(*) as');
        expect($relation)->toMatchArray(['count' => 5, 'distinct' => 5, 'phase' => 'call']);

        $raw = rowLike($dock['queries'], "where name = '?'");
        expect($raw)->toMatchArray(['count' => 3, 'distinct' => 2])
            ->and(collect($raw['variants'])->pluck('sample')->all())->toContain("select * from ships where name = 'Aurora'", "select * from ships where name = 'Borealis'")
            ->and(collect($raw['variants'])->firstWhere('sample', "select * from ships where name = 'Aurora'")['count'])->toBe(2);

        $fifty = rowLike($dock['queries'], 'exists(select');
        expect($fifty)->toMatchArray(['count' => 50, 'distinct' => 50, 'variants_truncated' => true])
            ->and($fifty['variants'])->toHaveCount(Caps::VARIANTS);
    });

    it('records the slowest single execution, not a mean', function () {
        $dock = componentNamed(updatePayload($this, 'fixture-dock', calls: ['audit']), 'fixture-dock');
        $fifty = rowLike($dock['queries'], 'exists(select');

        expect($fifty['max_ms'])->toBeGreaterThanOrEqual($fifty['time_ms'] / $fifty['count'])
            ->and($fifty['max_ms'])->toBeLessThanOrEqual($fifty['time_ms']);
    });
});

describe('origin', function () {
    it('names a component method with its line, and a template without one', function () {
        $fleet = componentNamed(bootPayload($this, 'fixture-fleet'), 'fixture-fleet');

        expect(rowLike($fleet['queries'], '"settings"')['origin'])->toMatchArray(['file' => 'Queries/Components.php'])
            ->and(rowLike($fleet['queries'], '"settings"')['origin']['line'])->toBeInt()
            ->and(rowLike($fleet['queries'], '"crews"')['origin'])->toBe(['file' => 'views/fleet.blade.php']);
    });

    it('gives no origin where no application frame is in reach', function () {
        $dock = componentNamed(updatePayload($this, 'fixture-dock'), 'fixture-dock');

        expect(rowLike($dock['queries'], '"ships" where "ships"."id"'))->not->toHaveKey('origin');
    });

    it('never emits an absolute path, a climbing one, or a compiled view', function () {
        $json = json_encode(bootPayload($this, 'fixture-fleet'));
        preg_match_all('#"file":"([^"]+)"#', (string) $json, $files);

        foreach ($files[1] as $file) {
            expect($file)->not->toStartWith('/')->not->toContain('..')->not->toContain('storage/framework/views');
        }
        expect($files[1])->not->toBeEmpty();
    });

    it('takes exactly one backtrace per row', function () {
        bootPayload($this, 'fixture-fleet');
        $ledger = app(RequestState::class)->queries;

        expect($ledger->backtraces)->toBe(count($ledger->rows));
    });

    it('stops taking backtraces at the cap, and says so', function () {
        $this->bootWith(environment: 'local', appProviders: [TwoBacktraces::class]);
        $payload = bootPayload($this, 'fixture-fleet');
        $withOrigin = collect($payload['components'])->flatMap(fn ($c) => $c['queries'] ?? [])->filter(fn ($r) => isset($r['origin']));

        expect($withOrigin->count())->toBeLessThanOrEqual(2)
            ->and(collect($payload['notes'])->pluck('code'))->toContain('origins_capped');
    });

    it('records what an inline template yields: no origin', function () {
        $inline = componentNamed(bootPayload($this, 'fixture-inline-crew'), 'fixture-inline-crew');

        expect($inline['queries'])->not->toBeEmpty();
        foreach ($inline['queries'] as $row) {
            expect($row)->not->toHaveKey('origin');
        }
    });

    it('resolves a Livewire 4 single-file component to its source, without a line', function () {
        if (! method_exists(Livewire\Livewire::getFacadeRoot(), 'addLocation')) {
            $this->markTestSkipped('single-file components are Livewire 4');
        }

        $sfc = componentNamed(bootPayload($this, 'fixture-sfc'), 'fixture-sfc');

        expect(rowLike($sfc['queries'], '"settings"')['origin'])->toBe(['file' => 'sfc/⚡fixture-sfc.blade.php'])
            ->and(rowLike($sfc['queries'], '"crews"')['origin'])->toBe(['file' => 'sfc/⚡fixture-sfc.blade.php']);
    });
});
