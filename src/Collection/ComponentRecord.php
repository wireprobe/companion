<?php

namespace Wireprobe\Companion\Collection;

/**
 * One component's lifecycle in this request, as boundary times (hrtime, ms)
 * and memory readings. Phases are derived from boundaries at emission, so they
 * tile: each starts where the previous one ended (decision 13).
 */
final class ComponentRecord
{
    public ?string $name = null;

    public ?string $parent = null;

    /** 'mount' when this request mounted it, 'update' when it was restored. */
    public string $path;

    /** First boundary: before('mount') or snapshot-verified; null when it was not witnessed. */
    public ?float $first = null;

    public ?int $firstMemory = null;

    public ?float $mountEnd = null;

    public ?float $hydrateAt = null;

    public int $openUpdates = 0;

    public ?float $lastUpdateFinish = null;

    public int $openCalls = 0;

    public ?float $lastCallFinish = null;

    public ?float $renderStart = null;

    public ?float $renderEnd = null;

    public ?float $destroyAt = null;

    public ?float $mountFinish = null;

    public ?int $lastMemory = null;

    /** The lifecycle phase open now, for the queries this component issues. */
    public ?string $phase = null;

    public function __construct(public readonly string $id, string $path)
    {
        $this->path = $path;
    }
}
