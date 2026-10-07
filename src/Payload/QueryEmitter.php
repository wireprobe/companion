<?php

namespace Wireprobe\Companion\Payload;

use Wireprobe\Companion\Collection\QueryLedger;
use Wireprobe\Companion\Collection\QueryRow;

/** The query ledger, as the contract's rows: exact counters, capped lists that say so. */
final class QueryEmitter
{
    public const ROWS_MAX = 100;

    public const VARIANTS_MAX = 25;

    public const ACROSS_MAX = 25;

    public const SQL_MAX_CHARS = 4096;

    /**
     * @return array{0: list<array<string, mixed>>, 1: bool} the owner's rows in first-seen order, and whether they were cut
     */
    public static function rows(QueryLedger $ledger, ?string $owner): array
    {
        $rows = [];
        foreach ($ledger->rows as $row) {
            if ($row->owner === $owner) {
                $rows[] = self::row($row);
            }
        }

        if (count($rows) <= self::ROWS_MAX) {
            return [$rows, false];
        }

        // Keep the largest by count, then restore execution order.
        usort($rows, fn ($a, $b) => $b['count'] <=> $a['count'] ?: $a['first_seq'] <=> $b['first_seq']);
        $rows = array_slice($rows, 0, self::ROWS_MAX);
        usort($rows, fn ($a, $b) => $a['first_seq'] <=> $b['first_seq']);

        return [$rows, true];
    }

    /** @return array<string, mixed> */
    public static function request(QueryLedger $ledger): array
    {
        $block = [
            'count' => Ints::safe($ledger->count),
            'time_ms' => round($ledger->time, 3),
            'duplicates' => Ints::safe($ledger->duplicates()),
        ];

        $across = [];
        foreach ($ledger->across as $entry) {
            if (count($entry['components']) < 2) {
                continue; // A shape confined to one component: its row already says everything.
            }
            $out = [];
            $withheld = $entry['withheld'];
            if ($withheld === null || $withheld['sql_kept']) {
                $out['sql'] = mb_substr($entry['sql'], 0, self::SQL_MAX_CHARS);
            }
            if ($withheld !== null) {
                $out['table'] = $withheld['table'];
                $out['withheld'] = $withheld['withheld'];
            }
            $out += [
                'count' => Ints::safe($entry['count']),
                'distinct' => Ints::safe(count($entry['hashes'])),
                'components' => Ints::safe(count($entry['components'])),
                'time_ms' => round($entry['time'], 3),
            ];
            $across[] = $out;
        }

        if ($across !== []) {
            usort($across, fn ($a, $b) => $b['count'] <=> $a['count']);
            $block['across'] = array_slice($across, 0, self::ACROSS_MAX);
            if (count($across) > self::ACROSS_MAX) {
                $block['across_truncated'] = true;
            }
        }

        return $block;
    }

    /** @return array<string, mixed> */
    private static function row(QueryRow $row): array
    {
        $out = [];
        if ($row->withheld === null || $row->withheld['sql_kept']) {
            $out['sql'] = mb_substr($row->sql, 0, self::SQL_MAX_CHARS);
        }
        $out += [
            'connection' => mb_substr($row->connection, 0, 256),
            'count' => Ints::safe($row->count),
            'distinct' => Ints::safe(count($row->variantCounts)),
            'time_ms' => round($row->time, 3),
            'max_ms' => round($row->max, 3),
            'first_seq' => Ints::safe($row->firstSeq),
        ];
        if ($row->phase !== null) {
            $out['phase'] = $row->phase;
        }
        if ($row->origin !== null) {
            $out['origin'] = $row->origin;
        }

        if ($row->withheld !== null) {
            $out['withheld'] = $row->withheld['withheld'];
            $out['table'] = mb_substr($row->withheld['table'], 0, 256);
            if (isset($row->withheld['column'])) {
                $out['column'] = mb_substr($row->withheld['column'], 0, 256);
            }

            return $out;
        }

        $variants = [];
        foreach ($row->variants as $hash => $variant) {
            $entry = ['bindings' => $variant['bindings']];
            if (isset($variant['sample'])) {
                $entry['sample'] = mb_substr($variant['sample'], 0, self::SQL_MAX_CHARS);
            }
            $entry['count'] = Ints::safe($row->variantCounts[$hash]);
            $entry['time_ms'] = round($variant['time'], 3);
            if ($variant['truncated'] || (isset($variant['sample']) && mb_strlen($variant['sample']) > self::SQL_MAX_CHARS)) {
                $entry['truncated'] = true;
            }
            $variants[] = $entry;
        }
        usort($variants, fn ($a, $b) => $b['count'] <=> $a['count']);
        $out['variants'] = array_slice($variants, 0, self::VARIANTS_MAX);
        if ($row->variantsTruncated || count($variants) > self::VARIANTS_MAX) {
            $out['variants_truncated'] = true;
        }

        return $out;
    }
}
