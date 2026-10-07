<?php

namespace Wireprobe\Companion\Collection;

use Wireprobe\Companion\Queries\SqlScanner;

/** Every query of one request: totals, rows by owner and shape, identical counts, and the cross-component rollup. */
final class QueryLedger
{
    public int $count = 0;

    public float $time = 0.0;

    /** @var array<string, int> request-wide identical-query hash => executions */
    public array $identical = [];

    /** @var array<string, QueryRow> owner + connection + shape => row, in first-seen order */
    public array $rows = [];

    /** @var array<string, array{sql: string, withheld: array{withheld: string, table: string, column?: string, sql_kept: bool}|null, count: int, time: float, hashes: array<string, true>, components: array<string, true>}> */
    public array $across = [];

    public int $backtraces = 0;

    /** @var array<string, array{0: SqlScanner, 1: array{withheld: string, table: string, column?: string, sql_kept: bool}|null}> per statement, so a repeated statement is scanned once */
    public array $scans = [];

    public function duplicates(): int
    {
        $duplicates = 0;
        foreach ($this->identical as $count) {
            $duplicates += $count - 1;
        }

        return $duplicates;
    }
}
