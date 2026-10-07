<?php

namespace Wireprobe\Companion\Collectors;

use Closure;
use Illuminate\Contracts\Foundation\Application;
use Throwable;
use Wireprobe\Companion\Collection\RequestState;

/**
 * ADR-0011 §6 boundary 2 and 3: a collector body that throws disables that
 * collector for the rest of the request, with a note, and never propagates.
 */
final class Guard
{
    public function __construct(private readonly Application $app) {}

    public function state(): RequestState
    {
        return $this->app->make(RequestState::class);
    }

    /**
     * @template T
     *
     * @param  Closure(RequestState): T  $body
     * @return T|null
     */
    public function run(string $collector, Closure $body): mixed
    {
        try {
            $state = $this->state();
            if (! $state->enabled($collector)) {
                return null;
            }

            return $body($state);
        } catch (Throwable) {
            try {
                $this->state()->disable($collector, "the {$collector} collector disabled itself after an error");
            } catch (Throwable) {
            }

            return null;
        }
    }
}
