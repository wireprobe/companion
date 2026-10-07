<?php

namespace Wireprobe\Companion\Tests\Fixtures;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
        $this->loadViewsFrom(__DIR__.'/views', 'fixtures');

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
        });
    }
}
