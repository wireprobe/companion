<?php

namespace Wireprobe\Companion\Exposure;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Throwable;
use Wireprobe\Companion\Support\Current;

/**
 * The one place that decides who receives the payload: the environment, the
 * WIREPROBE_ENABLED switch and the application's viewWireprobe gate — nothing
 * else (ADR-0013). The channels ask allows() once per request; the console
 * (wireprobe:status, about) reads the same verdict() and never evaluates the
 * gate, so the explanation cannot drift from the behaviour.
 *
 * Holds no per-request state: the gate's answer is memoized on the request.
 */
final class Exposure
{
    public const GATE = 'viewWireprobe';

    private const MEMO = 'wireprobe.gate';

    public function __construct(private readonly Application $app) {}

    public function environment(): string
    {
        return (string) $this->app->environment();
    }

    public function isLocal(): bool
    {
        return $this->app->isLocal();
    }

    public function enabledSource(): EnabledSource
    {
        $value = $this->configured();

        if ($value === null) {
            return EnabledSource::EnvironmentDefault;
        }

        return is_bool($this->parse($value)) ? EnabledSource::Explicit : EnabledSource::Unrecognized;
    }

    /**
     * Whether collection is on. Known at boot, unlike the gate. An unset value
     * resolves to isLocal(); an unrecognized one fails closed.
     */
    public function enabled(): bool
    {
        $value = $this->configured();

        if ($value === null) {
            return $this->isLocal();
        }

        return $this->parse($value) === true;
    }

    public function gateDefined(): bool
    {
        return Current::container()->make(Gate::class)->has(self::GATE);
    }

    public function verdict(): Verdict
    {
        if (! $this->enabled()) {
            return $this->enabledSource() === EnabledSource::EnvironmentDefault
                ? Verdict::DisabledOutsideLocal
                : Verdict::Disabled;
        }

        if ($this->isLocal()) {
            return $this->gateDefined() ? Verdict::GatedLocal : Verdict::EveryRequest;
        }

        return $this->gateDefined() ? Verdict::GatedOutsideLocal : Verdict::GateRequired;
    }

    /**
     * Whether this request receives the payload. The gate is asked at most once
     * per request, with the default guard's user; a gate that throws denies.
     */
    public function allows(Request $request): bool
    {
        $verdict = $this->verdict();

        if (! $verdict->emits()) {
            return false;
        }

        if (! $verdict->needsGate()) {
            return true;
        }

        if ($request->attributes->has(self::MEMO)) {
            return $request->attributes->get(self::MEMO) === true;
        }

        $allowed = $this->askGate($request);
        $request->attributes->set(self::MEMO, $allowed);

        return $allowed;
    }

    private function askGate(Request $request): bool
    {
        try {
            return Current::container()->make(Gate::class)->forUser($request->user())->allows(self::GATE);
        } catch (Throwable) {
            return false;
        }
    }

    /** The configured value; an empty string (`WIREPROBE_ENABLED=`) counts as unset. */
    private function configured(): mixed
    {
        $value = Current::container()->make('config')->get('wireprobe.enabled');

        return $value === '' ? null : $value;
    }

    private function parse(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_string($value)) {
            return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        }

        return null;
    }
}
