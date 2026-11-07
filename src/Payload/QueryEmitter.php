<?php

namespace Wireprobe\Companion\Payload;

use Wireprobe\Companion\Collection\QueryLedger;
use Wireprobe\Companion\Collection\QueryRow;
use Wireprobe\Companion\Collection\RequestState;

/**
 * The query ledger, as the contract's rows: exact counters, capped lists that
 * say so. Every cut marks the level it cut and adds a note (M6.2 §6).
 */
final class QueryEmitter
{
    /**
     * @return array{0: list<array<string, mixed>>, 1: bool} the owner's rows in first-seen order, and whether this level was cut
     */
    public static function rows(QueryLedger $ledger, ?string $owner, RequestState $state): array
    {
        $truncated = false;
        $rows = [];
        foreach ($ledger->rows as $row) {
            if ($row->owner === $owner) {
                $rows[] = self::row($row, $state, $truncated);
            }
        }

        if (count($rows) > Caps::ROWS) {
            // Keep the largest by count, then restore execution order.
            usort($rows, fn ($a, $b) => $b['count'] <=> $a['count'] ?: $a['first_seq'] <=> $b['first_seq']);
            $rows = array_slice($rows, 0, Caps::ROWS);
            usort($rows, fn ($a, $b) => $a['first_seq'] <=> $b['first_seq']);
            $truncated = true;
            $state->note('queries_capped', 'query rows past '.Caps::ROWS.' per component are cut, the largest kept');
        }

        return [$rows, $truncated];
    }

    /** @return array<string, mixed> */
    public static function request(QueryLedger $ledger, RequestState $state): array
    {
        $block = [
            'count' => Ints::safe($ledger->count),
            'time_ms' => round($ledger->time, 3),
            'duplicates' => Ints::safe($ledger->duplicates()),
        ];

        $clipped = false;
        $across = [];
        foreach ($ledger->across as $entry) {
            if (count($entry['components']) < 2) {
                continue; // A shape confined to one component: its row already says everything.
            }
            $out = [];
            $withheld = $entry['withheld'];
            if ($withheld === null || $withheld['sql_kept']) {
                $out['sql'] = Caps::clip($entry['sql'], Caps::SQL_CHARS, $clipped);
            }
            if ($withheld !== null) {
                $out['table'] = Caps::clip($withheld['table'], Caps::NAME_CHARS, $clipped);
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
            $block['across'] = array_slice($across, 0, Caps::ACROSS);
            if (count($across) > Caps::ACROSS) {
                $state->note('across_capped', 'cross-component entries past '.Caps::ACROSS.' are cut, the largest kept');
            }
            if (count($across) > Caps::ACROSS || $clipped) {
                $block['across_truncated'] = true;
            }
            if ($clipped) {
                $state->note('values_clipped', 'some values were shortened to fit the payload');
            }
        }

        return $block;
    }

    /** @return array<string, mixed> */
    private static function row(QueryRow $row, RequestState $state, bool &$truncated): array
    {
        $clipped = false;
        $out = [];
        if ($row->withheld === null || $row->withheld['sql_kept']) {
            $out['sql'] = Caps::clip($row->sql, Caps::SQL_CHARS, $clipped);
        }
        $out += [
            'connection' => Caps::clip($row->connection, Caps::NAME_CHARS, $clipped),
            'count' => Ints::safe($row->count),
            'distinct' => Ints::safe(count($row->variantCounts)),
            'time_ms' => round($row->time, 3),
            'max_ms' => round($row->max, 3),
            'first_seq' => Ints::safe($row->firstSeq),
        ];
        // Every run's number, only where there is more than the first to tell.
        if ($row->count > 1 && $row->runs !== []) {
            $out['runs'] = array_map(Ints::safe(...), $row->runs);
            if ($row->runsTruncated) {
                $out['runs_truncated'] = true;
            }
        }
        if ($row->phase !== null) {
            $out['phase'] = $row->phase;
        }
        if ($row->origin !== null) {
            $out['origin'] = $row->origin;
        }

        if ($row->withheld !== null) {
            $out['withheld'] = $row->withheld['withheld'];
            $out['table'] = Caps::clip($row->withheld['table'], Caps::NAME_CHARS, $clipped);
            if (isset($row->withheld['column'])) {
                $out['column'] = Caps::clip($row->withheld['column'], Caps::NAME_CHARS, $clipped);
            }
        } else {
            $variants = [];
            foreach ($row->variants as $hash => $variant) {
                $cut = $variant['truncated'];
                $entry = ['bindings' => $variant['bindings']];
                if (isset($variant['sample'])) {
                    $entry['sample'] = Caps::clip($variant['sample'], Caps::SQL_CHARS, $cut);
                }
                $entry['count'] = Ints::safe($row->variantCounts[$hash]);
                $entry['time_ms'] = round($row->variantTimes[$hash], 3);
                if ($cut) {
                    $entry['truncated'] = true;
                    $state->note('values_clipped', 'some values were shortened to fit the payload');
                }
                $variants[] = $entry;
            }
            usort($variants, fn ($a, $b) => $b['count'] <=> $a['count']);
            $out['variants'] = array_slice($variants, 0, Caps::VARIANTS);
            if ($row->variantsTruncated || count($variants) > Caps::VARIANTS) {
                $out['variants_truncated'] = true;
                $state->note('variants_capped', 'identical-query variants past '.Caps::VARIANTS.' per row are not listed; counts stay exact');
            }
        }

        if ($clipped) {
            $truncated = true;
            $state->note('values_clipped', 'some values were shortened to fit the payload');
        }

        return $out;
    }
}
