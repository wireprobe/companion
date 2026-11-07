<?php

namespace Wireprobe\Companion\Payload;

use Closure;
use Wireprobe\Companion\Collection\RequestState;

/**
 * The size cap. The extension drops a payload over 128 KiB whole; the package
 * keeps below its own cap by shedding detail in stages, least informative
 * first, so the counters, timings and the request's totals are the last thing
 * to go. Each stage marks what it cut and the payload says it was fitted.
 */
final class PayloadFit
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  Closure(array<string, mixed>): array<string, mixed>  $finish  adds the notes
     * @return array<string, mixed>
     */
    public function fit(array $payload, Closure $finish, RequestState $state): array
    {
        $out = $finish($payload);
        if (self::bytes($out) <= Caps::PAYLOAD_BYTES) {
            return $out;
        }

        foreach ($this->stages() as $reason => $stage) {
            $payload = $stage($payload);
            $state->note('payload_size_capped', "the payload was fitted under its size cap: {$reason}");
            $out = $finish($payload);
            if (self::bytes($out) <= Caps::PAYLOAD_BYTES) {
                return $out;
            }
        }

        return $out;
    }

    /**
     * UTF-8 bytes as the larger of the two channels' encodings writes them.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function bytes(array $payload): int
    {
        return strlen((string) json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_PARTIAL_OUTPUT_ON_ERROR));
    }

    /** @return array<string, Closure(array<string, mixed>): array<string, mixed>> */
    private function stages(): array
    {
        return [
            // The least informative detail goes first: First seen still numbers each row.
            'no run numbers' => fn (array $p) => $this->eachRowList($p, fn (array $rows) => array_map(
                function (array $row) {
                    if (! isset($row['runs'])) {
                        return $row;
                    }
                    unset($row['runs']);

                    return $row + ['runs_truncated' => true];
                },
                $rows,
            )),
            'one variant per query row' => fn (array $p) => $this->eachRowList($p, fn (array $rows) => array_map(
                fn (array $row) => isset($row['variants']) && count($row['variants']) > 1
                    ? ['variants' => array_slice($row['variants'], 0, 1), 'variants_truncated' => true] + $row
                    : $row,
                $rows,
            )),
            'no variants' => fn (array $p) => $this->eachRowList($p, fn (array $rows) => array_map(
                fn (array $row) => isset($row['variants']) && $row['variants'] !== []
                    ? ['variants' => [], 'variants_truncated' => true] + $row
                    : $row,
                $rows,
            )),
            // Rows go in steps, slowest kept: a page heavy enough to need this is the
            // page whose worst queries matter most, so no single step drops them all.
            ...$this->slowestRows(),
            'no query rows' => function (array $p) {
                $p = $this->eachRowList($p, fn () => [], cuts: true);
                if (isset($p['request']['queries']['across'])) {
                    unset($p['request']['queries']['across']);
                    $p['request']['queries']['across_truncated'] = true;
                }

                return $p;
            },
            'no validation or effects' => function (array $p) {
                foreach ($p['components'] ?? [] as $i => $component) {
                    if (isset($component['validation']) || isset($component['effects'])) {
                        unset($p['components'][$i]['validation'], $p['components'][$i]['effects']);
                        $p['components'][$i]['truncated'] = true;
                    }
                }

                return $p;
            },
            'no components' => function (array $p) {
                unset($p['components']);
                $p['truncated'] = true;

                return $p;
            },
        ];
    }

    /**
     * The slowest N query rows per component (and at request level), for N = 10, 5, 3, 1.
     *
     * @return array<string, Closure(array<string, mixed>): array<string, mixed>>
     */
    private function slowestRows(): array
    {
        $stages = [];
        foreach ([10 => 'ten', 5 => 'five', 3 => 'three', 1 => null] as $keep => $word) {
            $reason = $word === null ? 'the slowest query row per component' : "the slowest {$word} query rows per component";
            $stages[$reason] = fn (array $p) => $this->eachRowList($p, function (array $rows) use ($keep) {
                if (count($rows) <= $keep) {
                    return $rows;
                }
                usort($rows, fn ($a, $b) => $b['time_ms'] <=> $a['time_ms']);
                $rows = array_slice($rows, 0, $keep);
                usort($rows, fn ($a, $b) => $a['first_seq'] <=> $b['first_seq']);

                return $rows;
            }, cuts: true);
        }

        return $stages;
    }

    /**
     * Applies $change to every list of query rows, and marks a level whose list shrank when $cuts.
     *
     * @param  array<string, mixed>  $p
     * @param  Closure(list<array<string, mixed>>): list<array<string, mixed>>  $change
     * @return array<string, mixed>
     */
    private function eachRowList(array $p, Closure $change, bool $cuts = false): array
    {
        foreach ($p['components'] ?? [] as $i => $component) {
            if (! isset($component['queries'])) {
                continue;
            }
            $rows = $change($component['queries']);
            if ($cuts && count($rows) < count($component['queries'])) {
                $p['components'][$i]['truncated'] = true;
            }
            if ($rows === []) {
                unset($p['components'][$i]['queries']);
            } else {
                $p['components'][$i]['queries'] = $rows;
            }
        }

        if (isset($p['queries'])) {
            $rows = $change($p['queries']);
            if ($cuts && count($rows) < count($p['queries'])) {
                $p['request']['truncated'] = true;
            }
            if ($rows === []) {
                unset($p['queries']);
            } else {
                $p['queries'] = $rows;
            }
        }

        return $p;
    }
}
