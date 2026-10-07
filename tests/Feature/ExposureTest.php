<?php

use Illuminate\Support\Facades\Gate;
use Wireprobe\Companion\Exposure\EnabledSource;
use Wireprobe\Companion\Exposure\Exposure;
use Wireprobe\Companion\Exposure\Verdict;

function exposure(): Exposure
{
    return app(Exposure::class);
}

describe('enablement resolution', function () {
    it('resolves an unset value to isLocal()', function (string $env, bool $expected) {
        useEnvironment($env);
        setEnabled(null);

        expect(exposure()->enabled())->toBe($expected)
            ->and(exposure()->enabledSource())->toBe(EnabledSource::EnvironmentDefault);
    })->with([
        'local' => ['local', true],
        'testing' => ['testing', false],
        'staging' => ['staging', false],
        'production' => ['production', false],
        'development' => ['development', false],
    ]);

    it('honours an explicit value in both directions', function (string $env, mixed $value, bool $expected) {
        useEnvironment($env);
        setEnabled($value);

        expect(exposure()->enabled())->toBe($expected)
            ->and(exposure()->enabledSource())->toBe(EnabledSource::Explicit);
    })->with([
        'false in local' => ['local', false, false],
        'true in production' => ['production', true, true],
        'true in testing' => ['testing', true, true],
        'string "false" in local' => ['local', 'false', false],
        'string "true" in staging' => ['staging', 'true', true],
    ]);

    it('treats an empty value as unset', function () {
        useEnvironment('local');
        setEnabled('');

        expect(exposure()->enabled())->toBeTrue()
            ->and(exposure()->enabledSource())->toBe(EnabledSource::EnvironmentDefault);
    });

    it('fails closed on a value that is not a boolean', function () {
        useEnvironment('local');
        setEnabled('yes please');

        expect(exposure()->enabled())->toBeFalse()
            ->and(exposure()->enabledSource())->toBe(EnabledSource::Unrecognized)
            ->and(exposure()->verdict())->toBe(Verdict::Disabled);
    });

    it('is indifferent to app.debug in both directions', function (bool $debug) {
        config(['app.debug' => $debug]);

        foreach (['local', 'production'] as $env) {
            useEnvironment($env);
            setEnabled(null);
            expect(exposure()->enabled())->toBe($env === 'local');
        }
    })->with(['debug on' => [true], 'debug off' => [false]]);

    it('keeps "testing" off by default', function () {
        expect(app()->environment())->toBe('testing')
            ->and(exposure()->verdict())->toBe(Verdict::DisabledOutsideLocal)
            ->and(exposure()->allows(webRequest()))->toBeFalse();
    });
});

describe('the tier table', function () {
    it('maps every configuration to one verdict', function (string $env, ?bool $enabled, bool $gate, Verdict $verdict) {
        useEnvironment($env);
        setEnabled($enabled);
        if ($gate) {
            defineEmailGate();
        }

        expect(exposure()->verdict())->toBe($verdict);
    })->with([
        'local, no gate' => ['local', null, false, Verdict::EveryRequest],
        'local, gate' => ['local', null, true, Verdict::GatedLocal],
        'local, disabled' => ['local', false, true, Verdict::Disabled],
        'staging, not enabled' => ['staging', null, true, Verdict::DisabledOutsideLocal],
        'staging, enabled, no gate' => ['staging', true, false, Verdict::GateRequired],
        'staging, enabled, gate' => ['staging', true, true, Verdict::GatedOutsideLocal],
        'production, enabled, gate' => ['production', true, true, Verdict::GatedOutsideLocal],
        'development, enabled, no gate' => ['development', true, false, Verdict::GateRequired],
    ]);
});

describe('per-request decision', function () {
    it('admits every request in local without a gate, guests included', function () {
        useEnvironment('local');

        expect(exposure()->allows(webRequest()))->toBeTrue();
    });

    it('emits nothing outside local without a gate, whoever asks', function () {
        useEnvironment('production');
        setEnabled(true);
        signIn(developer());

        expect(exposure()->allows(webRequest()))->toBeFalse();
    });

    it('admits a user the gate passes and refuses one it does not', function (string $env) {
        useEnvironment($env);
        setEnabled(true);
        defineEmailGate();

        signIn(developer());
        expect(exposure()->allows(webRequest()))->toBeTrue();

        signIn(developer('someone@example.test'));
        expect(exposure()->allows(webRequest()))->toBeFalse();
    })->with(['staging', 'production']);

    it('denies a guest before a gate whose parameter is not nullable', function () {
        useEnvironment('production');
        setEnabled(true);
        $calls = 0;
        Gate::define('viewWireprobe', function (DevUser $user) use (&$calls) {
            $calls++;

            return true;
        });

        expect(exposure()->allows(webRequest()))->toBeFalse()
            ->and($calls)->toBe(0);
    });

    it('lets a guest reach a gate whose parameter is nullable', function () {
        useEnvironment('production');
        setEnabled(true);
        Gate::define('viewWireprobe', fn (?DevUser $user = null) => $user === null);

        expect(exposure()->allows(webRequest()))->toBeTrue();
    });

    it('honours a defined gate in local, and the environment-aware recipe admits', function () {
        useEnvironment('local');
        defineEmailGate();
        expect(exposure()->allows(webRequest()))->toBeFalse();

        Gate::define('viewWireprobe', fn (?DevUser $user = null) => app()->isLocal() || in_array($user?->email, ['dev@example.test'], true));
        expect(exposure()->allows(webRequest()))->toBeTrue();
    });

    it('denies, silently, when the gate throws', function () {
        useEnvironment('production');
        setEnabled(true);
        signIn(developer());
        Gate::define('viewWireprobe', fn () => throw new RuntimeException('broken gate'));

        expect(exposure()->allows(webRequest()))->toBeFalse();
    });

    it('lets a Gate::before hook admit, as Laravel does everywhere', function () {
        useEnvironment('production');
        setEnabled(true);
        defineEmailGate([]);
        Gate::before(fn () => true);
        signIn(developer());

        expect(exposure()->allows(webRequest()))->toBeTrue();
    });

    it('sees a user signed in through another guard as nobody', function () {
        useEnvironment('production');
        setEnabled(true);
        defineEmailGate();
        config(['auth.guards.admin' => ['driver' => 'session', 'provider' => 'users']]);
        signIn(developer(), 'admin');

        expect(exposure()->allows(webRequest()))->toBeFalse();
    });

    it('asks the gate once per request, and again for the next request', function () {
        useEnvironment('production');
        setEnabled(true);
        signIn(developer());
        $calls = 0;
        Gate::define('viewWireprobe', function ($user) use (&$calls) {
            $calls++;

            return true;
        });

        $first = webRequest();
        exposure()->allows($first);
        exposure()->allows($first);
        expect($calls)->toBe(1);

        exposure()->allows(webRequest());
        expect($calls)->toBe(2);
    });

    it('does not carry one request\'s answer into the next on a long-lived app', function () {
        useEnvironment('production');
        setEnabled(true);
        defineEmailGate();

        signIn(developer());
        expect(exposure()->allows(webRequest()))->toBeTrue();

        auth()->guard()->forgetUser();
        expect(exposure()->allows(webRequest()))->toBeFalse();
    });

    it('emits nothing when disabled, even for a user the gate passes', function () {
        useEnvironment('local');
        setEnabled(false);
        defineEmailGate();
        signIn(developer());

        expect(exposure()->allows(webRequest()))->toBeFalse();
    });
});
