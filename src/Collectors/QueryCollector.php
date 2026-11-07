<?php

namespace Wireprobe\Companion\Collectors;

use Illuminate\Database\Events\QueryExecuted;
use Livewire\Component;
use Wireprobe\Companion\Collection\QueryLedger;
use Wireprobe\Companion\Collection\QueryRow;
use Wireprobe\Companion\Collection\RequestState;
use Wireprobe\Companion\Payload\Caps;
use Wireprobe\Companion\Queries\Bindings;
use Wireprobe\Companion\Queries\Classifier;
use Wireprobe\Companion\Queries\OriginResolver;
use Wireprobe\Companion\Queries\SqlScanner;
use Wireprobe\Companion\Support\Current;

/**
 * Queries: DB::listen, attributed to the executing component
 * (Livewire::current(), exclusive) or to the component being restored between
 * snapshot-verified and hydrate (findings 6, 8), else to the request. All
 * grouping and counting happens here — the panel never regroups.
 */
final class QueryCollector
{
    public const NAME = 'queries';

    public function __construct(
        private readonly Guard $guard,
        private readonly Classifier $classifier,
        private readonly OriginResolver $origins,
        private readonly int $backtraceCap = Caps::BACKTRACES,
        private readonly int $shapeCap = Caps::SHAPES,
    ) {}

    public function record(QueryExecuted $event): void
    {
        $this->guard->run(self::NAME, function (RequestState $state) use ($event) {
            $ledger = $state->queries ??= new QueryLedger;

            $seq = $state->seq++;
            $ms = max(0.0, (float) $event->time);
            $ledger->count++;
            $ledger->time += $ms;

            $sql = (string) $event->sql;
            $connection = (string) $event->connectionName;
            $statement = hash('xxh128', $connection."\0".$sql);
            [$scan, $withheld] = $ledger->scans[$statement] ?? $this->scan($ledger, $statement, $event, $sql);

            // Identity from the complete values; the payload's shortened ones are for display only.
            $hash = Bindings::identity($statement, $event->bindings);
            [$bindings, $cut] = Bindings::normalize($event->bindings);
            $ledger->identical[$hash] = ($ledger->identical[$hash] ?? 0) + 1;

            [$owner, $component] = $this->owner($state);
            $shape = $scan->normalized;
            $shapeKey = hash('xxh128', $connection."\0".$shape);
            $key = ($owner ?? '')."\0".$shapeKey;

            $row = $ledger->rows[$key] ?? null;
            if ($row === null && count($ledger->rows) >= $this->shapeCap) {
                // Past the cap a new shape still counts at request level — count, time,
                // duplicates — but holds no row of its own (M6.2 §6).
                $state->note('shapes_capped', "query shapes past {$this->shapeCap} in this request are counted, not listed");

                return;
            }
            if ($row === null) {
                $phase = $owner !== null ? $state->component($owner)?->phase : null;
                $row = $ledger->rows[$key] = new QueryRow($owner, $connection, Caps::keep($shape), $seq, $phase, $withheld);
                $row->origin = $this->origin($state, $ledger, $component);
            }
            $row->add($hash, $ms, $bindings, $cut, $sql !== $shape ? Caps::keep($sql) : null, Caps::VARIANTS, $seq);

            if ($owner !== null) {
                $across = $ledger->across[$shapeKey]
                    ?? ['sql' => Caps::keep($shape), 'withheld' => $withheld, 'count' => 0, 'time' => 0.0, 'hashes' => [], 'components' => []];
                $across['count']++;
                $across['time'] += $ms;
                $across['hashes'][$hash] = true;
                $across['components'][$owner] = true;
                $ledger->across[$shapeKey] = $across;
            }
        });
    }

    /**
     * Scans a statement, and keeps the scan for its repeats while the cache is
     * inside its bounds: a request of many distinct, long statements is scanned
     * each time rather than held in memory.
     *
     * @return array{0: SqlScanner, 1: array{withheld: string, table: string, column?: string, sql_kept: bool}|null}
     */
    private function scan(QueryLedger $ledger, string $statement, QueryExecuted $event, string $sql): array
    {
        $connection = $event->connection;
        $scan = SqlScanner::scan($sql, (string) $connection->getDriverName());
        $result = [$scan, $this->classifier->classify($scan, (string) $connection->getTablePrefix())];

        $bytes = strlen($scan->normalized);
        if (count($ledger->scans) < Caps::SCANS && $ledger->scanBytes + $bytes <= Caps::SCAN_BYTES) {
            $ledger->scans[$statement] = $result;
            $ledger->scanBytes += $bytes;
        }

        return $result;
    }

    /** @return array{0: string|null, 1: Component|null} */
    private function owner(RequestState $state): array
    {
        $manager = $state->livewire;
        if ($manager === null) {
            $container = Current::container();
            $manager = $state->livewire = $container->bound('livewire') ? $container->make('livewire') : false;
        }
        $current = $manager === false ? null : $manager->current();
        if ($current instanceof Component) {
            return [$current->getId(), $current];
        }

        // Restoration runs before the component is on the stack (finding 6).
        return [$state->restoring, null];
    }

    /** @return array{file: string, line?: int}|null */
    private function origin(RequestState $state, QueryLedger $ledger, ?Component $component): ?array
    {
        if ($ledger->backtraces >= $this->backtraceCap) {
            $state->note('origins_capped', 'query rows past the per-request backtrace cap have no origin');

            return null;
        }

        $ledger->backtraces++;

        return $this->origins->resolve(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, OriginResolver::DEPTH), $component);
    }
}
