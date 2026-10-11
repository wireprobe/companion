<?php

namespace Wireprobe\Companion\Payload;

use Composer\InstalledVersions;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Throwable;
use Wireprobe\Companion\Collection\ComponentRecord;
use Wireprobe\Companion\Collection\QueryLedger;
use Wireprobe\Companion\Collection\RequestState;
use Wireprobe\Companion\Collectors\EffectCollector;
use Wireprobe\Companion\Collectors\LifecycleCollector;
use Wireprobe\Companion\Collectors\QueryCollector;
use Wireprobe\Companion\Collectors\ValidationCollector;
use Wireprobe\Companion\Contract;
use Wireprobe\Companion\Queries\CredentialTables;
use Wireprobe\Companion\Support\BootDiagnostics;
use Wireprobe\Companion\Support\Current;

/**
 * Builds the payload for one request from what the collectors recorded. The
 * versions are process-wide facts and read once; everything else comes from
 * the request's own state. Not final: the guard tests substitute a builder that fails.
 */
class PayloadBuilder
{
    /** RUNTIME_VERSION_MAX_CHARS in the extension's protocol. */
    private const VERSION_MAX_CHARS = 32;

    /** Request attribute set at Octane's RequestReceived: 'reset' or 'no-reset'. */
    public const WORKER = 'wireprobe.worker';

    /** @var array<string, string>|null */
    private ?array $versions = null;

    public function __construct(private readonly Application $app) {}

    /**
     * @param  'boot'|'update'  $phase
     * @return array<string, mixed>
     */
    public function build(string $phase, ?Request $request = null): array
    {
        $state = Current::state();

        $payload = [
            'v' => Contract::VERSION,
            'id' => bin2hex(random_bytes(8)),
            'phase' => $phase,
        ];

        $versions = $this->versions();
        if (isset($versions['companion'])) {
            $payload['companion'] = $versions['companion'];
        }

        $clipped = false;
        $app = array_intersect_key($versions, array_flip(['livewire', 'laravel', 'php']));
        $app['env'] = Caps::clip((string) $this->app->environment(), Caps::NAME_CHARS, $clipped);
        // Reported, never consulted: nothing in the payload depends on it.
        $app['debug'] = (bool) Current::container()->make('config')->get('app.debug');
        $payload['app'] = $app;

        // An empty array would encode as a JSON list, never as the object the
        // contract requires, so an empty block is omitted rather than emitted.
        $block = $this->request($state, $request);
        if ($block !== []) {
            $payload['request'] = $block;
        }

        $ledger = $state->enabled(QueryCollector::NAME) ? $state->queries : null;

        $components = [];
        foreach ($state->components as $record) {
            $components[] = $this->component($state, $record, $ledger);
        }
        // A component that queried without a recorded lifecycle still gets its rows.
        foreach ($this->unrecordedOwners($state, $ledger) as $owner) {
            $components[] = $this->component($state, new ComponentRecord($owner, 'update'), $ledger);
        }
        if (count($components) > Caps::COMPONENTS) {
            $components = array_slice($components, 0, Caps::COMPONENTS);
            $payload['truncated'] = true;
            $state->note('components_capped', 'components past '.Caps::COMPONENTS.' in this request are not listed');
        }
        if ($components !== []) {
            $payload['components'] = $components;
        }

        if ($ledger !== null) {
            [$rows, $cut] = QueryEmitter::rows($ledger, null, $state);
            if ($rows !== []) {
                $payload['queries'] = $rows;
            }
            if ($cut) {
                $payload['request']['truncated'] = true;
            }
        }

        if ($clipped) {
            $state->note('values_clipped', 'some values were shortened to fit the payload');
        }

        return (new PayloadFit)->fit($payload, fn (array $p) => $this->withNotes($p, $state), $state);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function withNotes(array $payload, RequestState $state): array
    {
        $notes = array_values($this->notes($state));
        if (count($notes) > Caps::NOTES) {
            $notes = array_slice($notes, 0, Caps::NOTES - 1);
            $notes[] = ['code' => 'notes_capped', 'reason' => 'more notes than the payload carries'];
            $payload['truncated'] = true;
        }
        if ($notes !== []) {
            $payload['notes'] = $notes;
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    private function request(RequestState $state, ?Request $request): array
    {
        $block = [];
        if ($state->startedAt !== null) {
            $block['duration_ms'] = round(max(0.0, (microtime(true) - $state->startedAt) * 1000), 3);
        }

        if ($state->enabled(QueryCollector::NAME) && $state->queries !== null) {
            $block['queries'] = QueryEmitter::request($state->queries, $state);
        }

        if ($request?->attributes->get(self::WORKER) === 'no-reset') {
            // Decision E: under a worker without memory_reset_peak_usage() the
            // peak is the worker's lifetime high-water mark, not this request's.
            $state->note('peak_unavailable', 'the request memory peak is omitted: a long-running worker on PHP 8.1 cannot reset it per request');
        } else {
            $block['memory'] = ['peak_allocated_bytes' => Ints::safe(memory_get_peak_usage(true))];
        }

        return $block;
    }

    /** @return array<string, mixed> */
    private function component(RequestState $state, ComponentRecord $record, ?QueryLedger $ledger): array
    {
        $clipped = false;
        $out = ['id' => Caps::clip($record->id, Caps::NAME_CHARS, $clipped)];
        if ($record->name !== null) {
            $out['name'] = Caps::clip($record->name, Caps::NAME_CHARS, $clipped);
        }
        if ($record->path === 'mount' && $record->parent !== null) {
            $out['parent'] = Caps::clip($record->parent, Caps::NAME_CHARS, $clipped);
        }

        if ($state->enabled(LifecycleCollector::NAME)) {
            $timings = LifecycleCollector::timings($record);
            if ($timings !== []) {
                $out['timings'] = $timings;
            }
            $net = LifecycleCollector::netBytes($record);
            if ($net !== null) {
                $out['memory'] = ['net_bytes' => Ints::safe($net)];
            }
        }

        if ($ledger !== null) {
            [$rows, $cut] = QueryEmitter::rows($ledger, $record->id, $state);
            if ($rows !== []) {
                $out['queries'] = $rows;
            }
            if ($cut) {
                $out['truncated'] = true;
            }
        }

        foreach ([
            'validation' => [ValidationCollector::NAME, $state->validation[$record->id] ?? [], Caps::VALIDATION, 'validation_capped', 'validation entries'],
            'effects' => [EffectCollector::NAME, $state->effects[$record->id] ?? [], Caps::EFFECTS, 'effects_capped', 'effects'],
        ] as $field => [$collector, $entries, $max, $code, $what]) {
            if ($entries === [] || ! $state->enabled($collector)) {
                continue;
            }
            $out[$field] = array_slice($entries, 0, $max);
            if (count($entries) > $max) {
                $out['truncated'] = true;
                $state->note($code, "{$what} past {$max} per component are not listed");
            }
        }

        if ($clipped || isset($state->clippedIn[$record->id])) {
            $out['truncated'] = true;
            $state->note('values_clipped', 'some values were shortened to fit the payload');
        }

        return $out;
    }

    /** @return list<string> */
    private function unrecordedOwners(RequestState $state, ?QueryLedger $ledger): array
    {
        $owners = [];
        foreach ($ledger === null ? [] : $ledger->rows as $row) {
            if ($row->owner !== null && ! isset($state->components[$row->owner])) {
                $owners[$row->owner] = true;
            }
        }
        foreach ([...array_keys($state->validation), ...array_keys($state->effects)] as $id) {
            if (! isset($state->components[$id])) {
                $owners[$id] = true;
            }
        }

        return array_keys($owners);
    }

    /** @return array<string, array{code: string, reason: string}> */
    private function notes(RequestState $state): array
    {
        $notes = [];
        foreach ($this->app->make(BootDiagnostics::class)->disabled() as $collector => $note) {
            $notes['boot|'.$collector] = ['code' => 'collector_disabled', 'reason' => mb_substr("{$collector}: {$note}", 0, Caps::MESSAGE_CHARS)];
        }
        foreach ($this->app->make(CredentialTables::class)->invalid() as $entry) {
            $notes['invalid|'.$entry] = ['code' => 'withheld_table_invalid', 'reason' => mb_substr("withheld_tables entry ignored, not a table name: {$entry}", 0, Caps::MESSAGE_CHARS)];
        }

        return $notes + $state->notes;
    }

    /** @return array<string, string> */
    private function versions(): array
    {
        return $this->versions ??= array_filter([
            'companion' => $this->package('wireprobe/companion'),
            'livewire' => $this->package('livewire/livewire'),
            'laravel' => $this->clip($this->app->version()),
            'php' => $this->clip(PHP_VERSION),
        ], fn (?string $version) => $version !== null && $version !== '');
    }

    private function package(string $name): ?string
    {
        try {
            $version = InstalledVersions::getPrettyVersion($name);
        } catch (Throwable) {
            return null;
        }

        return $version === null ? null : $this->clip(ltrim($version, 'v'));
    }

    private function clip(string $version): string
    {
        return mb_substr($version, 0, self::VERSION_MAX_CHARS);
    }
}
