<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Wireprobe\Companion\Console\StatusReport;
use Wireprobe\Companion\Exposure\Exposure;
use Wireprobe\Companion\Support\BootDiagnostics;

function status(): string
{
    $exit = Artisan::call('wireprobe:status');
    expect($exit)->toBe(0);

    return Artisan::output();
}

/** @return array<string, string> */
function aboutWireprobe(): array
{
    Artisan::call('about', ['--only' => 'wireprobe', '--json' => true]);
    $json = json_decode(Artisan::output(), true);

    return $json['wireprobe'] ?? [];
}

dataset('tiers', [
    'local, no gate' => ['local', null, false],
    'local, gate' => ['local', null, true],
    'local, disabled' => ['local', false, false],
    'staging, not enabled' => ['staging', null, true],
    'staging, enabled, no gate' => ['staging', true, false],
    'staging, enabled, gate' => ['staging', true, true],
    'production, enabled, gate' => ['production', true, true],
]);

it('prints the verdict the resolver acts on, for every tier', function (string $env, ?bool $enabled, bool $gate) {
    useEnvironment($env);
    setEnabled($enabled);
    if ($gate) {
        defineEmailGate();
    }

    $report = app(StatusReport::class);
    $out = status();

    // The printed sentence is the resolver's verdict…
    expect($out)->toContain($report->sentence());

    // …and it agrees with what a request in the same configuration receives.
    signIn(developer());
    $admitted = app(Exposure::class)->allows(webRequest());
    auth()->guard()->forgetUser();
    $guest = app(Exposure::class)->allows(webRequest());

    $summary = $report->summary();
    match (true) {
        str_starts_with($summary, 'emits nothing') => expect([$admitted, $guest])->toBe([false, false]),
        str_starts_with($summary, 'emits only for requests passing') => expect([$admitted, $guest])->toBe([true, false]),
        default => expect([$admitted, $guest])->toBe([true, true]),
    };
})->with('tiers');

it('carries the same facts in about --json', function (string $env, ?bool $enabled, bool $gate) {
    useEnvironment($env);
    setEnabled($enabled);
    if ($gate) {
        defineEmailGate();
    }

    $report = app(StatusReport::class);
    $about = aboutWireprobe();

    expect($about)->toMatchArray([
        'contract' => 'v1',
        'enabled' => $report->enabled(),
        'environment' => $env,
        'gate' => $gate ? 'defined' : 'not defined',
        'verdict' => $report->summary(),
    ])->and($about)->toHaveKey('version');
})->with('tiers');

it('reports the gate as defined without ever evaluating it', function () {
    useEnvironment('production');
    setEnabled(true);
    $calls = 0;
    Gate::define('viewWireprobe', function ($user = null) use (&$calls) {
        $calls++;

        return true;
    });

    expect(status())->toContain('defined');
    aboutWireprobe();
    expect($calls)->toBe(0);
});

it('warns about tunnels only on gateless local', function () {
    useEnvironment('local');
    expect(status())->toContain('tunnel');

    defineEmailGate();
    expect(status())->not->toContain('tunnel');
});

it('names a dev box that is not called local', function () {
    useEnvironment('development');
    setEnabled(true);

    expect(status())->toContain('the environment is "development", not "local", and no viewWireprobe gate is defined')
        ->toContain('?User $user = null');
});

it('says it is the console\'s view and what it cannot see', function () {
    expect(status())->toContain('This is the console\'s view')
        ->toContain('whether the user of a given request passes viewWireprobe');
});

it('reports cached configuration', function () {
    $path = app()->getCachedConfigPath();
    @mkdir(dirname($path), 0777, true);
    expect(file_exists($path))->toBeFalse();

    // Laravel 11+ memoizes the answer in the container; 10 checks the file every time.
    try {
        file_put_contents($path, '<?php return [];');
        app()->forgetInstance('config_loaded_from_cache');
        expect(status())->toContain('Configuration is cached');
    } finally {
        @unlink($path);
        app()->forgetInstance('config_loaded_from_cache');
    }

    expect(status())->not->toContain('Configuration is cached');
});

it('lists collectors disabled at boot', function () {
    app(BootDiagnostics::class)->disable('queries', 'DB::listen is not available');

    expect(status())->toContain('queries: DB::listen is not available');
});

it('still answers when disabled, with nothing of the package in the request path', function () {
    useEnvironment('local');
    setEnabled(false);

    $global = app(Kernel::class)->getGlobalMiddleware();
    expect(array_filter($global, fn ($m) => str_starts_with($m, 'Wireprobe\\')))->toBe([])
        ->and(status())->toContain('WIREPROBE_ENABLED is false')
        ->and(aboutWireprobe()['verdict'])->toBe('emits nothing (disabled)');
});

it('explains why "testing" is off', function () {
    expect(status())->toContain('"testing" stays off');
});

it('exits 0 even when the report cannot be built', function () {
    app()->bind(StatusReport::class, fn () => throw new RuntimeException('boom'));

    expect(Artisan::call('wireprobe:status'))->toBe(0)
        ->and(Artisan::output())->toContain('could not build its report');
});
