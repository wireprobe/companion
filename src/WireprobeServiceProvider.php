<?php

namespace Wireprobe\Companion;

use Illuminate\Support\ServiceProvider;

class WireprobeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/wireprobe.php', 'wireprobe');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/wireprobe.php' => $this->app->configPath('wireprobe.php'),
            ], 'wireprobe-config');
        }
    }
}
