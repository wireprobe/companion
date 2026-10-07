<?php

namespace Wireprobe\Companion;

use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\ServiceProvider;
use Throwable;
use Wireprobe\Companion\Console\StatusCommand;
use Wireprobe\Companion\Console\StatusReport;
use Wireprobe\Companion\Exposure\Exposure;
use Wireprobe\Companion\Support\BootDiagnostics;

class WireprobeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/wireprobe.php', 'wireprobe');

        // Process-wide by design: neither holds per-request state.
        $this->app->singleton(Exposure::class);
        $this->app->singleton(BootDiagnostics::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->bootConsole();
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
