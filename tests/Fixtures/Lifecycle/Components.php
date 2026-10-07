<?php

namespace Wireprobe\Companion\Tests\Fixtures\Lifecycle;

use Livewire\Attributes\Lazy;
use Livewire\Component;

/** Mount does measurable work, before any companion listener could see it. */
class Sleeper extends Component
{
    public static int $sleepMs = 20;

    public function mount(): void
    {
        usleep(self::$sleepMs * 1000);
    }

    public function render(): string
    {
        return '<div>slept</div>';
    }
}

/** Retains, or allocates and frees, a known amount of memory in mount(). */
class Allocator extends Component
{
    /** @var list<string> */
    public static array $retained = [];

    public bool $keep = true;

    public function mount(bool $keep = true): void
    {
        $this->keep = $keep;
        $block = str_repeat('x', 4 << 20);
        if ($keep) {
            self::$retained[] = $block;
        }
        unset($block);
    }

    public function render(): string
    {
        return '<div>allocated</div>';
    }
}

/** Updates, actions and a render() method that each take measurable time. */
class Editor extends Component
{
    public string $name = '';

    public string $note = '';

    public function updatedName(): void
    {
        usleep(10_000);
    }

    public function save(): void
    {
        usleep(15_000);
    }

    public function render(): string
    {
        usleep(12_000);

        return '<div>{{ $name }} {{ $note }}</div>';
    }
}

/** A parent whose template mounts two children. */
class Panel extends Component
{
    public function render(): string
    {
        return <<<'BLADE'
            <div>
                <livewire:fixture-badge :n="1" />
                <livewire:fixture-badge :n="2" />
            </div>
            BLADE;
    }
}

class Badge extends Component
{
    public int $n = 0;

    public function mount(int $n): void
    {
        $this->n = $n;
        Allocator::$retained[] = str_repeat('b', 1 << 20);
        usleep(5_000);
    }

    public function render(): string
    {
        return '<span>badge {{ $n }}</span>';
    }
}

/** Lazy: Livewire dehydrates a parameter container for it that is never mounted. */
#[Lazy]
class Deferred extends Component
{
    public function render(): string
    {
        return '<div>deferred</div>';
    }
}
