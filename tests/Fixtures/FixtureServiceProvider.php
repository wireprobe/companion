<?php

namespace Wireprobe\Companion\Tests\Fixtures;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Wireprobe\Companion\Queries\OriginResolver;

/** The application side of the tests: a component, a page, and one route per response kind. */
class FixtureServiceProvider extends ServiceProvider
{
    public const DOCUMENT = "<!doctype html>\n<html><body><p>plain</p></body></html>";

    public function boot(): void
    {
        Livewire::component('counter', Counter::class);
        Livewire::component('fixture-sleeper', Lifecycle\Sleeper::class);
        Livewire::component('fixture-allocator', Lifecycle\Allocator::class);
        Livewire::component('fixture-editor', Lifecycle\Editor::class);
        Livewire::component('fixture-panel', Lifecycle\Panel::class);
        Livewire::component('fixture-badge', Lifecycle\Badge::class);
        Livewire::component('fixture-deferred', Lifecycle\Deferred::class);
        Livewire::component('fixture-fleet', Queries\Fleet::class);
        Livewire::component('fixture-ship-card', Queries\ShipCard::class);
        Livewire::component('fixture-dock', Queries\Dock::class);
        Livewire::component('fixture-inline-crew', Queries\InlineCrew::class);
        Livewire::component('fixture-contact', Queries\ContactForm::class);
        Livewire::component('fixture-outbox', Queries\Outbox::class);
        Livewire::component('fixture-overflow', Queries\Overflow::class);
        Livewire::component('fixture-crowd', Queries\Crowd::class);
        Livewire::component('fixture-dot', Queries\Dot::class);

        Queries\Database::create();

        // Origins are relative to the project root. Here the "project" is tests/Fixtures,
        // so the test harness itself sits outside it, as Laravel's front controller does.
        $this->app->make(OriginResolver::class)->setRoot(__DIR__);

        // Livewire 4: a single-file component in a location of our own.
        if (method_exists(Livewire::getFacadeRoot(), 'addLocation')) {
            Livewire::addLocation(viewPath: __DIR__.'/sfc');
        }
        $this->loadViewsFrom(__DIR__.'/views', 'fixtures');

        // A page behind can:, which Livewire re-runs on every update (persistent middleware).
        Route::middleware(['web', 'can:viewFixture'])->get('/guarded/{name}', fn (string $name) => view('fixtures::component', ['name' => $name, 'params' => []])); // @phpstan-ignore argument.type

        Route::middleware('web')->group(function () {
            Route::get('/page', fn () => view('fixtures::page')); // @phpstan-ignore argument.type (a namespaced view Larastan cannot see)
            // One component on a page, with optional mount parameters from the query string.
            Route::get('/component/{name}', fn (string $name) => view('fixtures::component', ['name' => $name, 'params' => request()->query()])); // @phpstan-ignore argument.type
            Route::get('/plain', fn () => response(self::DOCUMENT));
            Route::get('/upper', fn () => response('<HTML><BODY>shout</BODY></HTML>'));
            Route::get('/no-body', fn () => response('<p>a fragment</p>'));
            Route::get('/json', fn () => ['ok' => true]);
            Route::get('/redirect', fn () => redirect('/plain'));
            Route::get('/public', fn () => response(self::DOCUMENT)->header('Cache-Control', 'public, max-age=60'));
            Route::get('/s-maxage', fn () => response(self::DOCUMENT)->header('Cache-Control', 's-maxage=60'));
            Route::get('/not-modified', fn () => response('', 304));
            Route::get('/download', fn () => response(self::DOCUMENT)->header('Content-Disposition', 'attachment; filename="a.html"'));
            Route::get('/streamed', fn () => new StreamedResponse(fn () => print (self::DOCUMENT), 200, ['Content-Type' => 'text/html']));
            Route::get('/boom', fn () => throw new RuntimeException('the application failed'));
            // A query after the response is built: channel B cannot see it.
            Route::get('/terminating', function () {
                app()->terminating(fn () => DB::select("select 'after the response' as late"));

                return response(self::DOCUMENT);
            });
        });
    }
}
