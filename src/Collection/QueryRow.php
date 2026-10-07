<?php

namespace Wireprobe\Companion\Collection;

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

    /** @var array<string, array{bindings: list<string|int|float|bool|null>, sample?: string, time: float, truncated: bool}> */
    public array $variants = [];

    public bool $variantsTruncated = false;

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
    public function add(string $hash, float $ms, array $bindings, bool $cut, ?string $sample, int $storeMax): void
    {
        $this->count++;
        $this->time += $ms;
        $this->max = max($this->max, $ms);
        $this->variantCounts[$hash] = ($this->variantCounts[$hash] ?? 0) + 1;

        if ($this->withheld !== null) {
            return; // A withheld row stores no values: counters and the hash only.
        }

        if (isset($this->variants[$hash])) {
            $this->variants[$hash]['time'] += $ms;

            return;
        }

        if (count($this->variants) >= $storeMax) {
            $this->variantsTruncated = true;

            return;
        }

        $variant = ['bindings' => $bindings, 'time' => $ms, 'truncated' => $cut];
        if ($sample !== null) {
            $variant['sample'] = $sample;
        }
        $this->variants[$hash] = $variant;
    }
}
