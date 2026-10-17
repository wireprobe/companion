<?php

namespace Wireprobe\Companion;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\ServiceProvider;
use Throwable;
use Wireprobe\Companion\Channels\DocumentChannel;
use Wireprobe\Companion\Channels\ResponseCheckpoint;
use Wireprobe\Companion\Channels\UpdateChannel;
use Wireprobe\Companion\Channels\WorkerBoundary;
use Wireprobe\Companion\Collection\RequestState;
use Wireprobe\Companion\Collectors\EffectCollector;
use Wireprobe\Companion\Collectors\Guard;
use Wireprobe\Companion\Collectors\LifecycleCollector;
use Wireprobe\Companion\Collectors\QueryCollector;
use Wireprobe\Companion\Collectors\ValidationCollector;
use Wireprobe\Companion\Console\StatusCommand;
use Wireprobe\Companion\Console\StatusReport;
use Wireprobe\Companion\Exposure\Exposure;
use Wireprobe\Companion\Payload\PayloadBuilder;
use Wireprobe\Companion\Queries\CredentialTables;
use Wireprobe\Companion\Queries\OriginResolver;
use Wireprobe\Companion\Support\BootDiagnostics;
use Wireprobe\Companion\Support\Capabilities;

class WireprobeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/wireprobe.php', 'wireprobe');

        // Process-wide by design: none of them holds per-request state.
        $this->app->singleton(Exposure::class);
        $this->app->singleton(BootDiagnostics::class);
        $this->app->singleton(PayloadBuilder::class);
        $this->app->singleton(Capabilities::class);
        $this->app->singleton(Guard::class);
        $this->app->singleton(CredentialTables::class);
        $this->app->singleton(OriginResolver::class);

        // Per-request: flushed by Octane between requests, and forgotten at the
        // request boundary by the document channel (the per-request rule).
        $this->app->scoped(RequestState::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->bootConsole();
        }

        // After every provider has booted: the middleware lands outside every
        // boot-time prepend, the checkpoint after every boot-time listener, and
        // the Livewire listener exists whatever the provider order (ADR-0011 §3).
        $this->app->booted(fn () => $this->bootChannels());
    }

    /**
     * A disabled install registers nothing — no listener, no middleware — so
     * WIREPROBE_ENABLED=false takes the package out of the request path. Never fatal.
     */
    private function bootChannels(): void
    {
        $diagnostics = $this->app->make(BootDiagnostics::class);

        try {
            if (! $this->app->make(Exposure::class)->enabled()) {
                return;
            }

            // The protections first, the emitting listener last, then arm: a fault
            // anywhere leaves the channels unarmed, so nothing is emitted at all.
            $capabilities = $this->app->make(Capabilities::class);
            $this->app->make('events')->listen(RequestHandled::class, [ResponseCheckpoint::class, 'handle']);

            if ($capabilities->octane()) {
                $this->app->make('events')->listen('Laravel\Octane\Events\RequestReceived', [WorkerBoundary::class, 'handle']);
            }

            $kernel = $this->app->bound(HttpKernel::class) ? $this->app->make(HttpKernel::class) : null;
            if (is_object($kernel) && method_exists($kernel, 'prependMiddleware')) { // @phpstan-ignore function.alreadyNarrowedType
                if (! method_exists($kernel, 'hasMiddleware') || ! $kernel->hasMiddleware(DocumentChannel::class)) { // @phpstan-ignore function.alreadyNarrowedType
                    $kernel->prependMiddleware(DocumentChannel::class);
                }
            } else {
                $diagnostics->disable('document channel', 'the HTTP kernel cannot prepend middleware');
            }

            if ($capabilities->livewireListen()) {
                $livewire = $this->app->make('livewire');
                $listen = fn (string $event, \Closure $callback) => $livewire->listen($event, $callback);
                $this->registerCollectors($capabilities, $listen, $diagnostics);
                $livewire->listen('response', $this->app->make(UpdateChannel::class)->listener());
            } else {
                $diagnostics->disable('update channel', 'Livewire::listen is not available');
                $diagnostics->disable(LifecycleCollector::NAME, 'Livewire::listen is not available');
            }

            $diagnostics->arm();
        } catch (Throwable $e) {
            $diagnostics->fail('registration failed, so nothing is emitted: '.$e->getMessage());
        }
    }

    /** @param  \Closure(string, \Closure): void  $listen */
    private function registerCollectors(Capabilities $capabilities, \Closure $listen, BootDiagnostics $diagnostics): void
    {
        $before = null;
        if ($capabilities->livewireBefore()) {
            $before = fn (string $event, \Closure $callback) => \Livewire\before($event, $callback);
        } else {
            $diagnostics->disable('mount timing', 'Livewire\\before is not available: mount_ms, total_ms and net_bytes are omitted for mounted components');
        }

        $this->app->make(LifecycleCollector::class)->register($listen, $before);

        $collector = $this->app->make(QueryCollector::class);
        $this->app->make('events')->listen(QueryExecuted::class, [$collector, 'record']);

        $this->app->make(ValidationCollector::class)->register($listen);
        $this->app->make(EffectCollector::class)->register($this->app->make('events'));
    }

    /**
     * The status surface is registered whether or not the package is enabled:
     * a disabled install still has to explain itself. Never fatal.
     */
    private function bootConsole(): void
    {
        try {
            $this->publishes([
                __DIR__.'/../config/wireprobe.php' => $this->app->configPath('wireprobe.php'),
            ], 'wireprobe-config');

            $this->commands([StatusCommand::class]);

            if (class_exists(AboutCommand::class)) {
                AboutCommand::add('Wireprobe', fn () => $this->app->make(StatusReport::class)->aboutRows());
            }
        } catch (Throwable $e) {
            $this->app->make(BootDiagnostics::class)->disable('console', 'registration failed: '.$e->getMessage());
        }
    }
}
