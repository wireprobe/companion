<?php

namespace Wireprobe\Companion\Tests\Fixtures;

use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Wireprobe\Companion\Payload\PayloadBuilder;

/** An application middleware that makes a response shared-cacheable on request. */
class MakePublic
{
    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);
        if ($request->hasHeader('X-Make-Public')) {
            $response->headers->set('Cache-Control', 'public, s-maxage=30');
        }

        return $response;
    }
}

/** An application provider that prepends from its own boot() — after the companion's boot(). */
class AppPrependsMiddleware extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->make(Kernel::class)->prependMiddleware(MakePublic::class);
    }
}

/** An application provider that changes the response after the pipeline. */
class AppChangesResponseLate extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(RequestHandled::class, function (RequestHandled $event) {
            if ($event->request->hasHeader('X-Make-Public-Late')) {
                $event->response->headers->set('Cache-Control', 'public, max-age=120');
            }
        });
    }
}

/** A builder that fails, for the guard tests. */
class FailingBuilder extends PayloadBuilder
{
    public function build(string $phase): array
    {
        throw new \RuntimeException('the builder failed');
    }
}

/** A builder whose payload cannot be encoded. */
class UnencodableBuilder extends PayloadBuilder
{
    public function build(string $phase): array
    {
        return ['v' => 1, 'id' => 'x', 'phase' => $phase, 'app' => ['env' => "\xB1\x31"]];
    }
}
