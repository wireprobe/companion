<?php

namespace App\Providers;

use App\Support\FaultingCredentialTables;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Wireprobe\Companion\Queries\CredentialTables;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CredentialTables::class, FaultingCredentialTables::class);
    }

    public function boot(): void
    {
        // Admits every visitor, guests included: the staging captures need a gate,
        // and the local ones honor it. Never a recipe for a real application.
        Gate::define('viewWireprobe', fn ($user = null) => true);

        if (request()->is('states/withheld')) {
            config()->push('wireprobe.withheld_tables', 'not a table!');
        }
    }
}
