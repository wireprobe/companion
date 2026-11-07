<?php

namespace Wireprobe\Companion\Collection;

/**
 * Everything collected for one request. Bound with scoped() and forgotten at
 * the request boundary, never held across requests (the per-request rule).
 */
final class RequestState
{
    /** Wall-clock start of the request (microtime), for request.duration_ms. */
    public ?float $startedAt = null;

    /**
     * False for a request that cannot carry a payload — not a Livewire update and
     * asking for JSON (a DataTables or API call): nothing is collected for it.
     */
    public bool $collecting = true;

    /** This request's Livewire manager, resolved once: `false` when none is bound. */
    public \Livewire\LivewireManager|false|null $livewire = null;

    public int $seq = 0;

    /** @var array<string, ComponentRecord> in first-boundary order */
    public array $components = [];

    /** The component being restored between snapshot-verified and hydrate. */
    public ?string $restoring = null;

    /** @var array<string, true> collectors disabled for the rest of this request */
    public array $disabled = [];

    /** @var array<string, array{code: string, reason: string}> */
    public array $notes = [];

    /** @var array<string, array<string, list<string>>> component id => key => rule names */
    public array $failedRules = [];

    /** @var array<string, list<array{key: string, messages: list<string>, rules?: list<string>}>> */
    public array $validation = [];

    /** @var array<string, list<array{type: string, name: string, queue?: string}>> */
    public array $effects = [];

    /** @var array<string, true> notification ids already recorded: one send, every channel */
    public array $notificationsSeen = [];

    /** The query collector's ledger, created on its first query. */
    public ?QueryLedger $queries = null;

    /** @var array<string, true> components whose collected values a collector shortened */
    public array $clippedIn = [];

    public function component(string $id): ?ComponentRecord
    {
        return $this->components[$id] ?? null;
    }

    public function note(string $code, string $reason): void
    {
        $this->notes[$code.'|'.$reason] = ['code' => $code, 'reason' => $reason];
    }

    public function disable(string $collector, string $reason): void
    {
        $this->disabled[$collector] = true;
        $this->note('collector_disabled', $reason);
    }

    public function enabled(string $collector): bool
    {
        return $this->collecting && ! isset($this->disabled[$collector]);
    }
}
