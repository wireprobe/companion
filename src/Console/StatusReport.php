<?php

namespace Wireprobe\Companion\Console;

use Composer\InstalledVersions;
use Illuminate\Contracts\Foundation\Application;
use Throwable;
use Wireprobe\Companion\Contract;
use Wireprobe\Companion\Exposure\EnabledSource;
use Wireprobe\Companion\Exposure\Exposure;
use Wireprobe\Companion\Exposure\Verdict;
use Wireprobe\Companion\Support\BootDiagnostics;

/**
 * What the console can say about this install: one text for both
 * `wireprobe:status` and the `about` section, built from the same resolver the
 * channels use. Everything here is the console's view, and the gate is reported
 * as defined or not, never evaluated.
 */
final class StatusReport
{
    public function __construct(
        private readonly Application $app,
        private readonly Exposure $exposure,
        private readonly BootDiagnostics $diagnostics,
    ) {}

    public function version(): string
    {
        try {
            return InstalledVersions::getPrettyVersion('wireprobe/companion') ?? 'unknown';
        } catch (Throwable) {
            return 'unknown';
        }
    }

    public function enabled(): string
    {
        $source = $this->exposure->enabledSource();
        $state = $this->exposure->enabled() ? 'yes' : 'no';

        return match ($source) {
            EnabledSource::EnvironmentDefault => "{$state} (environment default: WIREPROBE_ENABLED is not set)",
            EnabledSource::Explicit => "{$state} (WIREPROBE_ENABLED)",
            EnabledSource::Unrecognized => 'no (WIREPROBE_ENABLED is not true or false)',
        };
    }

    public function gate(): string
    {
        return $this->exposure->gateDefined() ? 'defined' : 'not defined';
    }

    public function configCached(): bool
    {
        return method_exists($this->app, 'configurationIsCached') && $this->app->configurationIsCached();
    }

    /** One line, for `about`. */
    public function summary(): string
    {
        if ($this->registrationFailed()) {
            return 'emits nothing (registration failed)';
        }

        return match ($this->exposure->verdict()) {
            Verdict::Disabled, Verdict::DisabledOutsideLocal => 'emits nothing (disabled)',
            Verdict::GateRequired => 'emits nothing (no viewWireprobe gate)',
            Verdict::GatedOutsideLocal, Verdict::GatedLocal => 'emits only for requests passing viewWireprobe',
            Verdict::EveryRequest => 'emits on every request',
        };
    }

    /** The verdict as a sentence. */
    public function sentence(): string
    {
        $env = $this->exposure->environment();
        if ($this->registrationFailed()) {
            return 'Wireprobe emits nothing, because its registration failed at boot (see the collectors disabled at boot).';
        }

        return match ($this->exposure->verdict()) {
            Verdict::Disabled => $this->exposure->enabledSource() === EnabledSource::Unrecognized
                ? 'Wireprobe emits nothing, because WIREPROBE_ENABLED is set to a value that is not true or false, which counts as disabled.'
                : 'Wireprobe emits nothing, because WIREPROBE_ENABLED is false.',
            Verdict::DisabledOutsideLocal => "Wireprobe emits nothing, because the environment is \"{$env}\", not \"local\", and WIREPROBE_ENABLED is not set.",
            Verdict::GateRequired => "Wireprobe emits nothing, because the environment is \"{$env}\", not \"local\", and no viewWireprobe gate is defined: outside \"local\" a gate is required.",
            Verdict::GatedOutsideLocal => 'Wireprobe emits only for requests that pass the viewWireprobe gate.',
            Verdict::GatedLocal => 'Wireprobe emits only for requests that pass the viewWireprobe gate: in "local" a defined gate is honored.',
            Verdict::EveryRequest => 'Wireprobe emits on every request.',
        };
    }

    public function nextStep(): ?string
    {
        $recipe = "Gate::define('viewWireprobe', fn (?User \$user = null) => in_array(\$user?->email, [...]))";

        return match ($this->exposure->verdict()) {
            Verdict::Disabled => $this->exposure->isLocal()
                ? 'Remove WIREPROBE_ENABLED, or set it to true, to enable it here.'
                : "Set WIREPROBE_ENABLED=true and define a viewWireprobe gate in a service provider: {$recipe}",
            Verdict::DisabledOutsideLocal => $this->exposure->environment() === 'testing'
                ? 'Nothing to do: "testing" stays off so that application tests never see the payload. Set WIREPROBE_ENABLED=true there only on purpose.'
                : "Set WIREPROBE_ENABLED=true in this environment and define a viewWireprobe gate in a service provider: {$recipe}",
            Verdict::GateRequired => "Define the gate in a service provider: {$recipe}. Keep the parameter nullable: Laravel never calls a gate whose first parameter is not nullable for a guest.",
            Verdict::GatedOutsideLocal => 'If a page you expect shows nothing, check that the user signed in through the default guard passes viewWireprobe.',
            Verdict::GatedLocal => 'If a local page shows nothing, the gate is denying it. To admit every local request, start the gate with app()->isLocal() || …',
            Verdict::EveryRequest => null,
        };
    }

    /** @return list<string> */
    public function warnings(): array
    {
        $warnings = [];
        $verdict = $this->exposure->verdict();

        if ($verdict === Verdict::EveryRequest) {
            $warnings[] = 'Every request emits, including requests that reach this machine through a tunnel (ngrok, Expose). Define a viewWireprobe gate to restrict it.';
        }

        if ($verdict === Verdict::GatedOutsideLocal || $verdict === Verdict::GateRequired) {
            $warnings[] = 'Outside "local", enabled means every request collects; the gate decides only who receives the payload. Enable it for a debugging session rather than leaving it on.';
        }

        if ($this->configCached()) {
            $warnings[] = 'Configuration is cached: a change to WIREPROBE_ENABLED takes effect only after php artisan config:clear (or a new config:cache).';
        }

        return $warnings;
    }

    /** Registration threw part-way at boot: the channels are not armed, whatever the verdict says. */
    public function registrationFailed(): bool
    {
        return $this->diagnostics->failed();
    }

    /** @return array<string, string> collector => note */
    public function bootDisablements(): array
    {
        return $this->diagnostics->disabled();
    }

    public function consoleNote(): string
    {
        return 'This is the console\'s view: a web request can resolve a different environment if the web server or container hands PHP another APP_ENV.';
    }

    /** What is never collected, by design: requests that cannot carry a payload. */
    public function notCollected(): string
    {
        return 'Not collected: a request that asks for JSON and is not a Livewire update (a DataTables or API call) — no payload can ride on its response.';
    }

    /** @return list<string> */
    public function unseen(): array
    {
        return [
            'whether the user of a given request passes viewWireprobe',
            'a response a shared cache may store (Cache-Control public or s-maxage, or a 304)',
            'a response that is neither an HTML document nor a Livewire update',
            'an environment resolved differently by the web server than by the console',
            'a header changed after the companion\'s last check: a later middleware or RequestHandled listener, or a web server, proxy or CDN rule',
        ];
    }

    /** @return array<string, string> */
    public function aboutRows(): array
    {
        return [
            'Version' => $this->version(),
            'Contract' => 'v'.Contract::VERSION,
            'Enabled' => $this->enabled(),
            'Environment' => $this->exposure->environment(),
            'Gate' => $this->gate(),
            'Verdict' => $this->summary(),
        ];
    }
}
