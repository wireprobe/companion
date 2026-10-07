<?php

namespace Wireprobe\Companion\Support;

use Illuminate\Contracts\Foundation\Application;

/**
 * The one place that asks which callable surfaces this install has
 * (ADR-0011 §2, §7). Everything else asks here, never a version number.
 * Not final: tests substitute a narrower install.
 */
class Capabilities
{
    public function __construct(private readonly Application $app) {}

    public function livewireListen(): bool
    {
        return $this->livewire() !== null && method_exists($this->livewire(), 'listen');
    }

    /** The early mount boundary (decision 19). */
    public function livewireBefore(): bool
    {
        return function_exists('Livewire\before');
    }

    public function livewireCurrent(): bool
    {
        return $this->livewire() !== null && method_exists($this->livewire(), 'current');
    }

    /**
     * Livewire 4's resolver for single- and multi-file component sources: the
     * one its own Factory uses, multi-file first. Null where it does not exist.
     *
     * @return (\Closure(string): ?string)|null
     */
    public function livewireSourceResolver(): ?\Closure
    {
        if (! $this->app->bound('livewire.finder')) {
            return null;
        }

        $finder = $this->app->make('livewire.finder');
        if (! is_object($finder)
            || ! method_exists($finder, 'resolveSingleFileComponentPath')
            || ! method_exists($finder, 'resolveMultiFileComponentPath')) {
            return null;
        }

        return function (string $name) use ($finder): ?string {
            $path = $finder->resolveMultiFileComponentPath($name) ?: $finder->resolveSingleFileComponentPath($name);

            return is_string($path) && $path !== '' ? $path : null;
        };
    }

    public function octane(): bool
    {
        return class_exists('Laravel\Octane\Events\RequestReceived');
    }

    public function peakReset(): bool
    {
        return function_exists('memory_reset_peak_usage');
    }

    private function livewire(): ?object
    {
        if (! $this->app->bound('livewire')) {
            return null;
        }

        $livewire = $this->app->make('livewire');

        return is_object($livewire) ? $livewire : null;
    }
}
