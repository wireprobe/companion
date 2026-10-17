<?php

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Wireprobe\Companion\Channels\DocumentChannel;
use Wireprobe\Companion\Channels\ResponseCheckpoint;
use Wireprobe\Companion\Console\StatusReport;
use Wireprobe\Companion\Payload\PayloadBuilder;
use Wireprobe\Companion\Tests\Fixtures\AppChangesResponseLate;
use Wireprobe\Companion\Tests\Fixtures\AppPrependsMiddleware;
use Wireprobe\Companion\Tests\Fixtures\FailingBuilder;
use Wireprobe\Companion\Tests\Fixtures\FixtureServiceProvider;
use Wireprobe\Companion\Tests\Fixtures\LateBrokenBootProvider;
use Wireprobe\Companion\Tests\Fixtures\UnencodableBuilder;
use Wireprobe\Companion\Tests\TestCase;

/** @return array{page: bool, update: bool} whether each channel emitted */
function emitted(TestCase $test): array
{
    app('livewire')->flushState();

    return [
        'page' => documentPayload((string) $test->get('/page')->getContent()) !== null,
        'update' => array_key_exists('__wireprobe', livewireUpdate($test)->json() ?? []),
    ];
}

function companionRegistered(): bool
{
    $middleware = globalMiddleware();
    $listeners = Event::getRawListeners()[RequestHandled::class] ?? [];

    return in_array(DocumentChannel::class, $middleware, true)
        || in_array([ResponseCheckpoint::class, 'handle'], $listeners, true);
}

describe('emission by tier, observed on real requests', function () {
    it('emits exactly where the status surface says it does', function (string $env, ?bool $enabled, bool $gate, array $developer, array $guest) {
        $this->bootWith(['wireprobe.enabled' => $enabled], $env);
        if ($gate) {
            defineEmailGate();
        }
        $summary = app(StatusReport::class)->summary();

        $this->actingAs(developer());
        expect(emitted($this))->toBe($developer);

        auth()->guard()->forgetUser();
        expect(emitted($this))->toBe($guest);

        // The console's sentence and the observed behaviour agree.
        match (true) {
            str_starts_with($summary, 'emits nothing') => expect([$developer, $guest])->each->toBe(['page' => false, 'update' => false]),
            str_starts_with($summary, 'emits only') => expect([$developer['page'], $guest['page']])->toBe([true, false]),
            default => expect([$developer['page'], $guest['page']])->toBe([true, true]),
        };
    })->with([
        'local, no gate' => ['local', null, false, ['page' => true, 'update' => true], ['page' => true, 'update' => true]],
        'local, gate' => ['local', null, true, ['page' => true, 'update' => true], ['page' => false, 'update' => false]],
        'local, disabled' => ['local', false, false, ['page' => false, 'update' => false], ['page' => false, 'update' => false]],
        'staging, not enabled' => ['staging', null, true, ['page' => false, 'update' => false], ['page' => false, 'update' => false]],
        'staging, enabled, no gate' => ['staging', true, false, ['page' => false, 'update' => false], ['page' => false, 'update' => false]],
        'staging, enabled, gate' => ['staging', true, true, ['page' => true, 'update' => true], ['page' => false, 'update' => false]],
        'production, enabled, gate' => ['production', true, true, ['page' => true, 'update' => true], ['page' => false, 'update' => false]],
    ]);

    it('asks the gate once per request', function () {
        $this->bootWith(['wireprobe.enabled' => true], 'production');
        $calls = 0;
        Gate::define('viewWireprobe', function ($user = null) use (&$calls) {
            $calls++;

            return true;
        });

        $this->get('/page');
        expect($calls)->toBe(1);

        $this->get('/page');
        expect($calls)->toBe(2);
    });

    it('denies a gate that throws, and emits nothing — not even a note', function () {
        $this->bootWith(['wireprobe.enabled' => true], 'production');
        Gate::define('viewWireprobe', fn () => throw new RuntimeException('broken gate'));
        $this->actingAs(developer());

        $html = (string) $this->get('/page')->assertOk()->getContent();
        expect($html)->not->toContain('wireprobe')
            ->and(livewireUpdate($this)->assertOk()->json())->not->toHaveKey('__wireprobe');
    });
});

describe('a disabled install', function () {
    it('registers no middleware and no listener', function (?string $env, ?bool $enabled) {
        $this->bootWith(['wireprobe.enabled' => $enabled], $env);

        expect(companionRegistered())->toBeFalse()
            ->and(emitted($this))->toBe(['page' => false, 'update' => false]);
    })->with([
        'testing, unset' => [null, null],
        'local, false' => ['local', false],
        'production, unset' => ['production', null],
    ]);

    it('registers both when enabled, and the middleware outermost', function () {
        $this->bootWith(environment: 'local', appProviders: [AppPrependsMiddleware::class]);

        $global = globalMiddleware();
        expect(companionRegistered())->toBeTrue()
            ->and($global[0])->toBe(DocumentChannel::class);
    });
});

describe('the shared-cache checkpoints', function () {
    it('skips a document an application middleware made public after boot()', function () {
        $this->bootWith(environment: 'local', appProviders: [AppPrependsMiddleware::class]);

        $response = $this->get('/plain', ['X-Make-Public' => '1']);
        expect($response->headers->get('Cache-Control'))->toContain('public')
            ->and((string) $response->getContent())->not->toContain('data-wireprobe');
    });

    it('takes the document block back when a RequestHandled listener makes it public', function () {
        $this->bootWith(environment: 'local', appProviders: [AppChangesResponseLate::class]);

        $response = $this->get('/plain', ['X-Make-Public-Late' => '1']);
        expect($response->headers->get('Cache-Control'))->toContain('public')
            ->and((string) $response->getContent())->toBe(FixtureServiceProvider::DOCUMENT);
    });

    it('takes the update payload back at either checkpoint', function (string $provider, string $header) {
        $this->bootWith(environment: 'local', appProviders: [$provider]);

        $response = livewireUpdate($this, [$header => '1'])->assertOk();
        expect($response->headers->get('Cache-Control'))->toContain('public')
            ->and($response->json())->not->toHaveKey('__wireprobe')
            ->and($response->json('components'))->toBeArray();
    })->with([
        'application middleware' => [AppPrependsMiddleware::class, 'X-Make-Public'],
        'RequestHandled listener' => [AppChangesResponseLate::class, 'X-Make-Public-Late'],
    ]);

    it('leaves private responses alone', function () {
        $this->bootWith(environment: 'local', appProviders: [AppPrependsMiddleware::class, AppChangesResponseLate::class]);

        expect(documentPayload((string) $this->get('/plain')->getContent()))->not->toBeNull()
            ->and(livewireUpdate($this)->json())->toHaveKey('__wireprobe');
    });
});

describe('the guard boundaries', function () {
    it('emits nothing at all when registration failed part-way, whatever the cache headers', function () {
        $this->bootWith(environment: 'local', appProviders: [LateBrokenBootProvider::class, AppPrependsMiddleware::class]);

        $public = livewireUpdate($this, ['X-Make-Public' => '1'])->assertOk();
        expect($public->headers->get('Cache-Control'))->toContain('public')
            ->and($public->json())->not->toHaveKey('__wireprobe')
            ->and(livewireUpdate($this)->assertOk()->json())->not->toHaveKey('__wireprobe')
            ->and((string) $this->get('/page')->assertOk()->getContent())->not->toContain('data-wireprobe');

        $report = app(StatusReport::class);
        expect($report->registrationFailed())->toBeTrue()
            ->and($report->summary())->toBe('emits nothing (registration failed)')
            ->and($report->bootDisablements())->toHaveKey('companion');
    });

    it('drops the payload, never the response, when the builder fails', function () {
        $this->bootWith(environment: 'local');
        app()->instance(PayloadBuilder::class, new FailingBuilder(app()));

        $html = (string) $this->get('/page')->assertOk()->getContent();
        expect($html)->not->toContain('data-wireprobe')->toContain('count 0');

        $update = livewireUpdate($this)->assertOk()->json();
        expect($update)->not->toHaveKey('__wireprobe')
            ->and($update['components'][0]['effects']['html'] ?? '')->toContain('count 1');
    });

    it('drops a payload that cannot be encoded, and the update still succeeds', function () {
        $this->bootWith(environment: 'local');
        app()->instance(PayloadBuilder::class, new UnencodableBuilder(app()));

        expect((string) $this->get('/plain')->assertOk()->getContent())->not->toContain('data-wireprobe')
            ->and(livewireUpdate($this)->assertOk()->json())->not->toHaveKey('__wireprobe');
    });

    it('lets an application exception through, untouched', function () {
        $this->bootWith(environment: 'local');
        $this->withoutExceptionHandling();

        expect(fn () => $this->get('/boom'))->toThrow(RuntimeException::class, 'the application failed');
    });

    it('leaves the application\'s error response to its handler', function () {
        $this->bootWith(environment: 'local');

        $this->get('/boom')->assertStatus(500);
    });
});
