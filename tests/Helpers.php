<?php

use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use Wireprobe\Companion\Tests\TestCase;

/**
 * A signed-in user for the gate tests.
 *
 * @property-read string|null $email
 */
final class DevUser extends GenericUser {}

function useEnvironment(string $env): void
{
    app()['env'] = $env;
}

function setEnabled(mixed $value): void
{
    config(['wireprobe.enabled' => $value]);
}

function developer(string $email = 'dev@example.test'): DevUser
{
    return new DevUser(['id' => 1, 'email' => $email, 'remember_token' => null]);
}

/** A request whose user resolves through the default guard, as Laravel's AuthServiceProvider wires it. */
function webRequest(): Request
{
    $request = Request::create('/');
    $request->setUserResolver(fn ($guard = null) => auth()->guard($guard)->user());

    return $request;
}

function signIn(DevUser $user, ?string $guard = null): void
{
    auth()->guard($guard)->setUser($user);
}

/**
 * The docs' email-list gate, non-nullable on purpose unless asked.
 *
 * @param  list<string>  $emails
 */
function defineEmailGate(array $emails = ['dev@example.test'], bool $nullable = false): void
{
    $nullable
        ? Gate::define('viewWireprobe', fn (?DevUser $user = null) => in_array($user?->email, $emails, true))
        : Gate::define('viewWireprobe', fn (DevUser $user) => in_array($user->email, $emails, true));
}

/** Validates against the vendored contract schema; returns the validator's error text, or null. */
function contractErrors(mixed $payload): ?string
{
    static $schema = null;
    $schema ??= (string) file_get_contents(__DIR__.'/../contract/src/protocol/companion.schema.json');

    $data = json_decode((string) json_encode($payload));
    $result = (new Validator)->validate($data, $schema);
    if ($result->isValid()) {
        return null;
    }

    $error = $result->error();

    return $error === null ? 'invalid' : (string) json_encode((new ErrorFormatter)->format($error), JSON_UNESCAPED_SLASHES);
}

/** @return array<string, mixed>|null the decoded `data-wireprobe` block of an HTML document */
function documentPayload(string $html): ?array
{
    if (! preg_match('#<script type="application/json" data-wireprobe>(.*?)</script>#s', $html, $m)) {
        return null;
    }

    $decoded = json_decode($m[1], true);

    return is_array($decoded) ? $decoded : null;
}

function documentBlockCount(string $html): int
{
    return substr_count($html, 'data-wireprobe');
}

/**
 * Renders /page, then sends one real Livewire update for its counter — the
 * request the browser would send — and returns the test response.
 *
 * @param  array<string, string>  $headers
 */
function livewireUpdate(TestCase $test, array $headers = []): TestResponse // @phpstan-ignore missingType.generics (TestResponse is generic from Laravel 11 only)
{
    // A server starts each request with Livewire's statics fresh; one test process does not.
    app('livewire')->flushState();
    $html = (string) $test->get('/page')->getContent();
    preg_match('#wire:snapshot="([^"]+)"#', $html, $snapshot);
    expect($snapshot)->not->toBeEmpty('the page rendered no component');

    $path = parse_url((string) app('livewire')->getUpdateUri(), PHP_URL_PATH) ?: '/livewire/update';

    return $test
        ->withoutMiddleware(csrfMiddleware())
        ->withHeaders(['X-Livewire' => '1'] + $headers)
        ->postJson($path, [
            'components' => [[
                'snapshot' => html_entity_decode($snapshot[1] ?? '', ENT_QUOTES),
                'updates' => (object) [],
                'calls' => [['path' => '', 'method' => 'increment', 'params' => []]],
            ]],
        ]);
}

/**
 * @param  array<string, mixed>  $params
 * @return array<string, mixed> the boot payload of /component/{name}
 */
function bootPayload(TestCase $test, string $name, array $params = []): array
{
    app('livewire')->flushState();
    // Garbage earlier tests left behind must not be collected inside the measured request.
    gc_collect_cycles();
    $html = (string) $test->get('/component/'.$name.($params ? '?'.http_build_query($params) : ''))->assertOk()->getContent();
    $payload = documentPayload($html);
    expect($payload)->not->toBeNull('the page carried no payload');

    return $payload ?? [];
}

/**
 * Renders /component/{name}, then sends one Livewire update for it with these
 * property updates and action calls, and returns the update's payload.
 *
 * @param  array<string, mixed>  $updates
 * @param  list<string>  $calls
 * @return array<string, mixed>
 */
function updatePayload(TestCase $test, string $name, array $updates = [], array $calls = []): array
{
    app('livewire')->flushState();
    // Garbage earlier tests left behind must not be collected inside the measured request.
    gc_collect_cycles();
    $html = (string) $test->get('/component/'.$name)->getContent();
    preg_match('#wire:snapshot="([^"]+)"#', $html, $snapshot);

    return updateFromSnapshot($test, html_entity_decode($snapshot[1] ?? '', ENT_QUOTES), $updates, $calls)['__wireprobe'] ?? [];
}

/**
 * One Livewire update from a given snapshot; returns the whole response JSON,
 * whose components[0].snapshot feeds the next commit.
 *
 * @param  array<string, mixed>  $updates
 * @param  list<string>  $calls
 * @return array<string, mixed>
 */
function updateFromSnapshot(TestCase $test, string $snapshot, array $updates = [], array $calls = []): array
{
    $path = parse_url((string) app('livewire')->getUpdateUri(), PHP_URL_PATH) ?: '/livewire/update';

    $json = $test
        ->withoutMiddleware(csrfMiddleware())
        ->withHeaders(['X-Livewire' => '1'])
        ->postJson($path, ['components' => [[
            'snapshot' => $snapshot,
            'updates' => (object) $updates,
            'calls' => array_map(fn (string $method) => ['path' => '', 'method' => $method, 'params' => []], $calls),
        ]]])
        ->assertOk()
        ->json();

    expect($json)->toHaveKey('__wireprobe');

    return $json;
}

/**
 * @param  array<string, mixed>  $payload
 * @return array<string, mixed> the payload's entry for the first component with this name
 */
function componentNamed(array $payload, string $name): array
{
    foreach ($payload['components'] ?? [] as $component) {
        if (($component['name'] ?? null) === $name) {
            return $component;
        }
    }

    throw new RuntimeException("no component named {$name} in the payload");
}

/**
 * A Livewire update without assertions on the payload, for measurements.
 *
 * @param  list<string>  $calls
 */
function updateFromSnapshotRaw(TestCase $test, string $snapshot, array $calls = []): void
{
    $path = parse_url((string) app('livewire')->getUpdateUri(), PHP_URL_PATH) ?: '/livewire/update';

    $test->withoutMiddleware(csrfMiddleware())
        ->withHeaders(['X-Livewire' => '1'])
        ->postJson($path, ['components' => [[
            'snapshot' => $snapshot,
            'updates' => (object) [],
            'calls' => array_map(fn (string $method) => ['path' => '', 'method' => $method, 'params' => []], $calls),
        ]]])
        ->assertOk();
}

/**
 * The CSRF middleware of every Laravel major the grid runs: 13's
 * PreventRequestForgery, 11–12's ValidateCsrfToken, and 10's VerifyCsrfToken
 * with Testbench's own subclass of it.
 *
 * @return list<string>
 */
function csrfMiddleware(): array
{
    return array_values(array_filter([
        'Illuminate\Foundation\Http\Middleware\PreventRequestForgery',
        'Illuminate\Foundation\Http\Middleware\ValidateCsrfToken',
        'Illuminate\Foundation\Http\Middleware\VerifyCsrfToken',
        'Orchestra\Testbench\Http\Middleware\VerifyCsrfToken',
    ], 'class_exists'));
}

/**
 * Livewire 4 on PHP 8.4+ restores a model-bound property as a native lazy proxy:
 * its query runs on first use, in that phase, not at hydrate (Livewire's IsLazy).
 */
function restoresModelsLazily(): bool
{
    return PHP_VERSION_ID >= 80400 && trait_exists('Livewire\Features\SupportModels\IsLazy');
}

/** @return list<string> the HTTP kernel's global middleware — Laravel 10's kernel has no getGlobalMiddleware() */
function globalMiddleware(): array
{
    $kernel = app(Kernel::class);

    return array_values(method_exists($kernel, 'getGlobalMiddleware') // @phpstan-ignore function.alreadyNarrowedType (absent on Laravel 10)
        ? $kernel->getGlobalMiddleware()
        : (fn () => $this->middleware)->call($kernel));
}
