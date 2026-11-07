<?php

namespace Wireprobe\Companion\Collection;

use Wireprobe\Companion\Payload\Caps;

/**
 * One statement shape in one component (or at request level): exact counters
 * over every execution, and up to a cap of stored variants — one per
 * identical query (the same real statement with the same bindings).
 */
final class QueryRow
{
    public int $count = 0;

    public float $time = 0.0;

    public float $max = 0.0;

    /** @var array<string, int> identical-query hash => executions; exact, uncapped — distinct is its size */
    public array $variantCounts = [];

    /** @var array<string, float> identical-query hash => summed time; exact, uncapped, like the counts */
    public array $variantTimes = [];

    /**
     * The stored values of the most-executed variants, at most the cap: a
     * variant not stored replaces the least-executed stored one as soon as it
     * has run more often, so the stored set is always the top by count.
     *
     * @var array<string, array{bindings: list<string|int|float|bool|null>, sample?: string, truncated: bool}>
     */
    public array $variants = [];

    public bool $variantsTruncated = false;

    /** @var list<int> the request-wide number of each execution, ascending, at most the cap */
    public array $runs = [];

    public bool $runsTruncated = false;

    /** @var array{file: string, line?: int}|null */
    public ?array $origin = null;

    /**
     * @param  array{withheld: string, table: string, column?: string, sql_kept: bool}|null  $withheld
     */
    public function __construct(
        public readonly ?string $owner,
        public readonly string $connection,
        public readonly string $sql,
        public readonly int $firstSeq,
        public readonly ?string $phase,
        public readonly ?array $withheld,
    ) {}

    /**
     * @param  list<string|int|float|bool|null>  $bindings
     */
    public function add(string $hash, float $ms, array $bindings, bool $cut, ?string $sample, int $storeMax, ?int $seq = null): void
    {
        $this->count++;
        if ($seq !== null) {
            if (count($this->runs) < Caps::RUNS) {
                $this->runs[] = $seq;
            } else {
                $this->runsTruncated = true;
            }
        }
        $this->time += $ms;
        $this->max = max($this->max, $ms);
        $count = $this->variantCounts[$hash] = ($this->variantCounts[$hash] ?? 0) + 1;
        $this->variantTimes[$hash] = ($this->variantTimes[$hash] ?? 0.0) + $ms;

        if ($this->withheld !== null || isset($this->variants[$hash])) {
            return; // A withheld row stores no values: counters and the hash only.
        }

        if (count($this->variants) >= $storeMax) {
            $this->variantsTruncated = true;
            $least = null;
            foreach ($this->variants as $stored => $_) {
                if ($least === null || $this->variantCounts[$stored] <= $this->variantCounts[$least]) {
                    $least = $stored; // On a tie the later one goes, so the earlier ones stay.
                }
            }
            if ($least === null || $count <= $this->variantCounts[$least]) {
                return;
            }
            unset($this->variants[$least]);
        }

        $variant = ['bindings' => $bindings, 'truncated' => $cut];
        if ($sample !== null) {
            $variant['sample'] = $sample;
        }
        $this->variants[$hash] = $variant;
    }
}
