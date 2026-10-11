<?php

namespace App\Providers;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Wireprobe\Companion\Channels\DocumentChannel;
use Wireprobe\Companion\Channels\ResponseCheckpoint;
use Wireprobe\Companion\Queries\CredentialTables;

/** Credential tables that fail once per worker: a collector fault in exactly the first request. */
class FlakyOnceCredentialTables extends CredentialTables
{
    public static int $failures = 1;

    public function framework(): array
    {
        if (self::$failures > 0) {
            self::$failures--;

            throw new \RuntimeException('injected fault, once per worker');
        }

        return parent::framework();
    }
}

/** The Octane lanes' probe: a header gate, a fault in the first request, an allocation, and the worker's registrations. */
class OctaneProbeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CredentialTables::class, FlakyOnceCredentialTables::class);
    }

    public function boot(): void
    {
        // Admits only a request that carries X-Allow: the gate is asked per request.
        Gate::define('viewWireprobe', fn ($user = null) => request()->hasHeader('X-Allow'));

        Route::middleware('web')->group(function () {
            Route::get('/octane/alloc', function () {
                $block = str_repeat('x', ((int) request('mb', 0)) << 20);
                unset($block);

                return response('<!doctype html><html><body>allocated</body></html>');
            });
            Route::get('/octane/state', function () {
                $kernel = app(Kernel::class);
                $global = method_exists($kernel, 'getGlobalMiddleware') ? $kernel->getGlobalMiddleware() : (fn () => $this->middleware)->call($kernel);
                $listeners = Event::getRawListeners()[RequestHandled::class] ?? [];

                return [
                    'pid' => getmypid(),
                    'document_channel' => count(array_filter($global, fn ($m) => $m === DocumentChannel::class)),
                    'checkpoint' => count(array_filter($listeners, fn ($l) => $l === [ResponseCheckpoint::class, 'handle'])),
                ];
            });
        });
    }
}
