<?php

namespace Wireprobe\Companion\Collectors;

use Closure;
use Livewire\Component;
use Wireprobe\Companion\Collection\ComponentRecord;
use Wireprobe\Companion\Collection\RequestState;

/**
 * Timings and memory: boundary times on the lifecycle triggers Livewire itself
 * consumes (ADR-0011 §4), the first mount boundary from Livewire\before
 * (decision 19). Every listener is variadic, reads only positions stable since
 * 3.4.5, and ignores a component whose lifecycle it did not open.
 */
final class LifecycleCollector
{
    public const NAME = 'timings';

    public function __construct(private readonly Guard $guard) {}

    /** @param  Closure(string, Closure): void  $listen */
    public function register(Closure $listen, ?Closure $before): void
    {
        if ($before !== null) {
            $before('mount', fn (mixed ...$args) => $this->beforeMount($args[0] ?? null));
        }

        $listen('mount', fn (mixed ...$args) => $this->mount($args[0] ?? null, $args[3] ?? null));
        $listen('snapshot-verified', fn (mixed ...$args) => $this->snapshotVerified($args[0] ?? null));
        $listen('hydrate', fn (mixed ...$args) => $this->hydrate($args[0] ?? null));
        $listen('update', fn (mixed ...$args) => $this->open($args[0] ?? null, 'update'));
        $listen('call', fn (mixed ...$args) => $this->open($args[0] ?? null, 'call'));
        $listen('render', fn (mixed ...$args) => $this->render($args[0] ?? null));
        $listen('destroy', fn (mixed ...$args) => $this->destroy($args[0] ?? null));
    }

    public static function now(): float
    {
        return hrtime(true) / 1e6;
    }

    private function beforeMount(mixed $component): void
    {
        $this->guard->run(self::NAME, function (RequestState $state) use ($component) {
            if (! $component instanceof Component) {
                return;
            }

            $record = $state->components[$component->getId()] ??= new ComponentRecord($component->getId(), 'mount');
            $record->first = self::now();
            $record->firstMemory = memory_get_usage(false);
            $record->phase = 'mount';
        });
    }

    private function mount(mixed $component, mixed $parent): ?Closure
    {
        return $this->guard->run(self::NAME, function (RequestState $state) use ($component, $parent) {
            if (! $component instanceof Component) {
                return null;
            }

            $id = $component->getId();
            $record = $state->components[$id] ??= new ComponentRecord($id, 'mount');
            if ($record->first === null) {
                // A witnessed loss (ADR-0011 §2a): Livewire\before('mount') did not precede it.
                $state->note('mount_boundary_missing', 'mount timing and memory are omitted: the early mount boundary did not fire');
            }
            $record->name = $component->getName();
            $record->parent = $parent instanceof Component ? $parent->getId() : null;
            $record->mountEnd = self::now();
            $record->phase = 'render';

            return function (mixed ...$args) use ($record) {
                $this->guard->run(self::NAME, function () use ($record) {
                    $record->mountFinish = self::now();
                    $record->lastMemory = memory_get_usage(false);
                    $record->phase = null;
                });

                return null; // unchanged: we never alter what Livewire passes through
            };
        });
    }

    private function snapshotVerified(mixed $snapshot): void
    {
        $this->guard->run(self::NAME, function (RequestState $state) use ($snapshot) {
            $id = is_array($snapshot) ? ($snapshot['memo']['id'] ?? null) : null;
            if (! is_string($id) || $id === '') {
                return;
            }

            $record = $state->components[$id] = new ComponentRecord($id, 'update');
            $record->name = is_string($snapshot['memo']['name'] ?? null) ? $snapshot['memo']['name'] : null;
            $record->first = self::now();
            $record->firstMemory = memory_get_usage(false);
            $record->phase = 'hydrate';
            $state->restoring = $id;
        });
    }

    private function hydrate(mixed $component): void
    {
        $this->guard->run(self::NAME, function (RequestState $state) use ($component) {
            if (! $component instanceof Component) {
                return;
            }

            $id = $component->getId();
            if ($state->restoring === $id) {
                $state->restoring = null;
            }

            $record = $state->components[$id] ?? null;
            if ($record === null) {
                // A witnessed loss: hydrate without the snapshot-verified boundary before it.
                $record = $state->components[$id] = new ComponentRecord($id, 'update');
                $state->note('restoration_boundary_missing', 'hydrate timing is omitted: the restoration boundary did not fire');
            }
            $record->name ??= $component->getName();
            $record->hydrateAt = self::now();
            $record->phase = 'render';
        });
    }

    /** `update` and `call`: a span from the trigger to its finisher. */
    private function open(mixed $component, string $phase): ?Closure
    {
        return $this->guard->run(self::NAME, function (RequestState $state) use ($component, $phase) {
            if (! $component instanceof Component || ($record = $state->component($component->getId())) === null) {
                return null;
            }

            $phase === 'update' ? $record->openUpdates++ : $record->openCalls++;
            $record->phase = $phase;

            return function (mixed ...$args) use ($record, $phase) {
                $this->guard->run(self::NAME, function () use ($record, $phase) {
                    if ($phase === 'update') {
                        $record->openUpdates = max(0, $record->openUpdates - 1);
                        $record->lastUpdateFinish = self::now();
                        $open = $record->openUpdates;
                    } else {
                        $record->openCalls = max(0, $record->openCalls - 1);
                        $record->lastCallFinish = self::now();
                        $open = $record->openCalls;
                    }
                    if ($open === 0) {
                        // Until the next trigger, only the component's own render() runs.
                        $record->phase = 'render';
                    }
                });

                return null; // unchanged: we never alter what Livewire passes through
            };
        });
    }

    private function render(mixed $component): ?Closure
    {
        return $this->guard->run(self::NAME, function (RequestState $state) use ($component) {
            if (! $component instanceof Component || ($record = $state->component($component->getId())) === null) {
                return null;
            }

            $record->renderStart = self::now();
            $record->phase = 'render';

            return function (mixed ...$args) use ($record) {
                $this->guard->run(self::NAME, function () use ($record) {
                    $record->renderEnd = self::now();
                    $record->phase = 'dehydrate';
                });

                return null; // unchanged: we never alter what Livewire passes through
            };
        });
    }

    private function destroy(mixed $component): void
    {
        $this->guard->run(self::NAME, function (RequestState $state) use ($component) {
            if (! $component instanceof Component || ($record = $state->component($component->getId())) === null) {
                return;
            }

            $record->destroyAt = self::now();
            $record->lastMemory = memory_get_usage(false);
            $record->phase = null;
        });
    }

    /**
     * The component's timings as the contract defines them; a phase that did
     * not happen is omitted, never zero.
     *
     * @return array<string, float>
     */
    public static function timings(ComponentRecord $r): array
    {
        $ms = fn (?float $from, ?float $to) => ($from !== null && $to !== null) ? round(max(0.0, $to - $from), 3) : null;

        $t = [];
        if ($r->path === 'mount') {
            $t['mount_ms'] = $ms($r->first, $r->mountEnd);
            $previous = $r->mountEnd;
        } else {
            $t['hydrate_ms'] = $ms($r->first, $r->hydrateAt);
            $previous = $r->hydrateAt;
            if ($r->lastUpdateFinish !== null) {
                $t['update_ms'] = $ms($previous, $r->lastUpdateFinish);
                $previous = $r->lastUpdateFinish;
            }
            if ($r->lastCallFinish !== null) {
                $t['call_ms'] = $ms($previous, $r->lastCallFinish);
                $previous = $r->lastCallFinish;
            }
        }

        if ($r->renderEnd !== null) {
            $t['render_ms'] = $ms($previous, $r->renderEnd);
            $t['view_ms'] = $ms($r->renderStart, $r->renderEnd);
            $previous = $r->renderEnd;
        }

        // A mounted component's last boundary is its mount finisher: after
        // destroy, Livewire still writes the snapshot into the HTML. That is
        // dehydrate work, so dehydrate runs to it and the phases still tile.
        $last = $r->path === 'mount' ? ($r->mountFinish ?? $r->destroyAt) : $r->destroyAt;
        $t['dehydrate_ms'] = $ms($previous, $last);
        $t['total_ms'] = $ms($r->first, $last);

        return array_filter($t, fn (?float $v) => $v !== null);
    }

    public static function netBytes(ComponentRecord $r): ?int
    {
        return ($r->first !== null && $r->firstMemory !== null && $r->lastMemory !== null)
            ? $r->lastMemory - $r->firstMemory
            : null;
    }
}
