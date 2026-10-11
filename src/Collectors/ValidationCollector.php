<?php

namespace Wireprobe\Companion\Collectors;

use Closure;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Wireprobe\Companion\Collection\RequestState;
use Wireprobe\Companion\Payload\Caps;

/**
 * Validation: keys and the framework's messages from the error bag at
 * dehydrate, and rule names only where this request's ValidationException
 * recorded them (finding 12). The submitted input itself is never read.
 */
final class ValidationCollector
{
    public const NAME = 'validation';

    public function __construct(private readonly Guard $guard) {}

    /** @param  Closure(string, Closure): void  $listen */
    public function register(Closure $listen): void
    {
        $listen('exception', fn (mixed ...$args) => $this->exception($args[0] ?? null, $args[1] ?? null));
        $listen('dehydrate', fn (mixed ...$args) => $this->dehydrate($args[0] ?? null));
    }

    private function exception(mixed $component, mixed $exception): void
    {
        $this->guard->run(self::NAME, function (RequestState $state) use ($component, $exception) {
            if (! $component instanceof Component || ! $exception instanceof ValidationException) {
                return;
            }

            $id = $component->getId();
            foreach ($exception->validator->failed() as $key => $rules) {
                $names = array_map('strval', array_keys((array) $rules));
                $state->failedRules[$id][(string) $key] = array_values(array_unique([...($state->failedRules[$id][(string) $key] ?? []), ...$names]));
            }
        });
    }

    private function dehydrate(mixed $component): void
    {
        $this->guard->run(self::NAME, function (RequestState $state) use ($component) {
            // getErrorBag() is public on every release since the floor; checked anyway (ADR-0011 §2).
            if (! $component instanceof Component || ! method_exists($component, 'getErrorBag')) { // @phpstan-ignore function.alreadyNarrowedType
                return;
            }

            $id = $component->getId();
            $clipped = false;
            $entries = [];
            foreach ($component->getErrorBag()->messages() as $key => $messages) {
                $messages = array_values((array) $messages);
                $clipped = $clipped || count($messages) > Caps::MESSAGES;
                // Loops, not array_map: an arrow function would capture $clipped by value.
                $entry = ['key' => Caps::clip((string) $key, Caps::NAME_CHARS, $clipped), 'messages' => []];
                foreach (array_slice($messages, 0, Caps::MESSAGES) as $message) {
                    $entry['messages'][] = Caps::clip((string) $message, Caps::MESSAGE_CHARS, $clipped);
                }
                $rules = $state->failedRules[$id][(string) $key] ?? [];
                if ($rules !== []) {
                    $clipped = $clipped || count($rules) > Caps::MESSAGES;
                    foreach (array_slice($rules, 0, Caps::MESSAGES) as $rule) {
                        $entry['rules'][] = Caps::clip($rule, Caps::NAME_CHARS, $clipped);
                    }
                }
                $entries[] = $entry;
            }

            if ($entries !== []) {
                $state->validation[$id] = $entries;
            }
            if ($clipped) {
                $state->clippedIn[$id] = true;
            }
        });
    }
}
