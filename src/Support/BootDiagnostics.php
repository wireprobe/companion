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
