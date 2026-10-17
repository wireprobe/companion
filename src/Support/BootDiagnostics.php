<?php

namespace Wireprobe\Companion\Support;

/**
 * Collectors disabled at boot because a surface they need is missing
 * (ADR-0011 §2). Process-wide on purpose: a missing surface stays missing for
 * the life of the process, so on a long-running worker it is reported on every
 * request. Per-request state never lives here.
 */
final class BootDiagnostics
{
    /** @var array<string, string> collector => note */
    private array $disabled = [];

    /** Set once every registration has succeeded; both channels emit only when it is. */
    private bool $armed = false;

    /** Set when registration threw part-way: the channels stay unarmed for the life of the process. */
    private bool $failed = false;

    public function arm(): void
    {
        $this->armed = true;
    }

    public function fail(string $note): void
    {
        $this->failed = true;
        $this->disable('companion', $note);
    }

    public function failed(): bool
    {
        return $this->failed;
    }

    /**
     * Whether boot completed. An incomplete boot may have registered a channel
     * without the checkpoints that keep it out of a shareable response, so it
     * emits nothing at all (Livewire listeners cannot be taken back).
     */
    public function armed(): bool
    {
        return $this->armed;
    }

    public function disable(string $collector, string $note): void
    {
        $this->disabled[$collector] = $note;
    }

    /** @return array<string, string> */
    public function disabled(): array
    {
        return $this->disabled;
    }
}
