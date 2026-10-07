<?php

namespace Wireprobe\Companion;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\ServiceProvider;
use Throwable;
use Wireprobe\Companion\Channels\DocumentChannel;
use Wireprobe\Companion\Channels\ResponseCheckpoint;
use Wireprobe\Companion\Channels\UpdateChannel;
use Wireprobe\Companion\Console\StatusCommand;
use Wireprobe\Companion\Console\StatusReport;
use Wireprobe\Companion\Exposure\Exposure;
use Wireprobe\Companion\Payload\PayloadBuilder;
use Wireprobe\Companion\Support\BootDiagnostics;

class WireprobeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/wireprobe.php', 'wireprobe');

        // Process-wide by design: none of them holds per-request state.
        $this->app->singleton(Exposure::class);
        $this->app->singleton(BootDiagnostics::class);
        $this->app->singleton(PayloadBuilder::class);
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

            $livewire = $this->app->bound('livewire') ? $this->app->make('livewire') : null;
            // Capability checks (ADR-0011 §2): always true on the releases installed here, not on every release.
            if (is_object($livewire) && method_exists($livewire, 'listen')) { // @phpstan-ignore function.alreadyNarrowedType
                $livewire->listen('response', $this->app->make(UpdateChannel::class)->listener());
            } else {
                $diagnostics->disable('update channel', 'Livewire::listen is not available');
            }

            $kernel = $this->app->bound(HttpKernel::class) ? $this->app->make(HttpKernel::class) : null;
            if (is_object($kernel) && method_exists($kernel, 'prependMiddleware')) { // @phpstan-ignore function.alreadyNarrowedType
                if (! method_exists($kernel, 'hasMiddleware') || ! $kernel->hasMiddleware(DocumentChannel::class)) { // @phpstan-ignore function.alreadyNarrowedType
                    $kernel->prependMiddleware(DocumentChannel::class);
                }
            } else {
                $diagnostics->disable('document channel', 'the HTTP kernel cannot prepend middleware');
            }

            $this->app->make('events')->listen(RequestHandled::class, [ResponseCheckpoint::class, 'handle']);
        } catch (Throwable $e) {
            $diagnostics->disable('companion', 'registration failed: '.$e->getMessage());
        }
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
