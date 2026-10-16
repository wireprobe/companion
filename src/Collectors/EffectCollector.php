<?php

namespace Wireprobe\Companion\Collectors;

use Illuminate\Contracts\Events\Dispatcher;
use Livewire\Component;
use Wireprobe\Companion\Collection\RequestState;
use Wireprobe\Companion\Payload\Caps;
use Wireprobe\Companion\Support\Current;

/**
 * Effects: a queued job, a mail being sent, a notification being sent —
 * type and name only, never a payload, a body or a recipient (decision 6),
 * attributed to the component executing when it happened.
 */
final class EffectCollector
{
    public const NAME = 'effects';

    public function __construct(
        private readonly Guard $guard,
    ) {}

    public function register(Dispatcher $events): void
    {
        $events->listen('Illuminate\Queue\Events\JobQueued', fn (object $event) => $this->job($event));
        $events->listen('Illuminate\Mail\Events\MessageSending', fn (object $event) => $this->mail($event));
        $events->listen('Illuminate\Notifications\Events\NotificationSending', fn (object $event) => $this->notification($event));
    }

    private function job(object $event): void
    {
        $this->record(function () use ($event) {
            $job = $event->job ?? null;
            $name = match (true) {
                is_object($job) && method_exists($job, 'displayName') => (string) $job->displayName(),
                is_object($job) => get_class($job),
                default => (string) $job,
            };
            $effect = ['type' => 'job', 'name' => $name];
            // Laravel 10's JobQueued has no queue property: no queue is reported there.
            if (property_exists($event, 'queue')) {
                $queue = is_string($event->queue) && $event->queue !== '' ? $event->queue : $this->defaultQueue($event);
                if ($queue !== null) {
                    $effect['queue'] = $queue;
                }
            }

            return $effect;
        });
    }

    /**
     * The event carries the queue as dispatched: null for a job sent to its
     * connection's default queue, which the connection's configuration names.
     */
    private function defaultQueue(object $event): ?string
    {
        $connection = property_exists($event, 'connectionName') ? $event->connectionName : null;
        if (! is_string($connection) || $connection === '') {
            return null;
        }
        $queue = Current::container()->make('config')->get("queue.connections.{$connection}.queue");

        return is_string($queue) && $queue !== '' ? $queue : null;
    }

    private function mail(object $event): void
    {
        $this->record(function () use ($event) {
            $data = property_exists($event, 'data') && is_array($event->data) ? $event->data : [];
            $mailable = $data['__laravel_mailable'] ?? null;

            // Laravel 10 does not name the mailable on this event.
            return ['type' => 'mail', 'name' => is_string($mailable) && $mailable !== '' ? $mailable : 'mail'];
        });
    }

    private function notification(object $event): void
    {
        $this->record(function () use ($event) {
            $notification = $event->notification ?? null;

            return ['type' => 'notification', 'name' => is_object($notification) ? get_class($notification) : 'notification'];
        });
    }

    /** @param  callable(): array{type: string, name: string, queue?: string}  $effect */
    private function record(callable $effect): void
    {
        $this->guard->run(self::NAME, function (RequestState $state) use ($effect) {
            $current = Current::component();
            if ($current === null) {
                return; // Outside a component: the contract carries effects per component only.
            }

            $id = $current->getId();
            if (count($state->effects[$id] ?? []) > Caps::EFFECTS) {
                return; // One past the cap is kept, so the payload knows it was cut.
            }
            $clipped = false;
            $entry = [];
            foreach ($effect() as $field => $value) {
                // A loop, not array_map: an arrow function would capture $clipped by value.
                $entry[$field] = Caps::clip($value, Caps::NAME_CHARS, $clipped);
            }
            if ($entry['name'] === '') {
                return;
            }
            $state->effects[$id][] = $entry;
            if ($clipped) {
                $state->clippedIn[$id] = true;
            }
        });
    }
}
