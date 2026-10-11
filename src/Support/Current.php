<?php

namespace Wireprobe\Companion\Support;

use Illuminate\Container\Container;
use Livewire\Component;
use Wireprobe\Companion\Collection\RequestState;

/**
 * The application handling THIS request. Under Octane every request runs on a
 * sandbox clone of the application (Container::getInstance() is set to it), so
 * an Application captured at boot is the wrong one for anything per-request:
 * its state is never reset, and the request's own middleware reads another.
 * Everything per-request resolves here; only process-wide facts (capabilities,
 * the credential tables, versions) may use a captured Application.
 */
final class Current
{
    public static function container(): Container
    {
        return Container::getInstance();
    }

    public static function state(): RequestState
    {
        return self::container()->make(RequestState::class);
    }

    /** The request boundary: this request's state starts empty. */
    public static function resetState(): void
    {
        self::container()->forgetInstance(RequestState::class);
    }

    /** The component Livewire is executing, if any (`current()` is `false` on an empty stack). */
    public static function component(): ?Component
    {
        $container = self::container();
        $current = $container->bound('livewire') ? $container->make('livewire')->current() : null;

        return $current instanceof Component ? $current : null;
    }
}
