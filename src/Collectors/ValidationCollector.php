<?php

namespace Wireprobe\Companion\Collectors;

use Closure;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Wireprobe\Companion\Collection\RequestState;

/**
 * Validation: keys and the framework's messages from the error bag at
 * dehydrate, and rule names only where this request's ValidationException
 * recorded them (finding 12). The submitted input itself is never read.
 */
final class ValidationCollector
{
    public const NAME = 'validation';

    public const ENTRIES_MAX = 50;

    public const MESSAGES_MAX = 10;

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

            $entries = [];
            foreach ($component->getErrorBag()->messages() as $key => $messages) {
                $entry = [
                    'key' => mb_substr((string) $key, 0, 256),
                    'messages' => array_map(
                        fn ($m) => mb_substr((string) $m, 0, 1024),
                        array_slice(array_values((array) $messages), 0, self::MESSAGES_MAX),
                    ),
                ];
                $rules = $state->failedRules[$component->getId()][(string) $key] ?? [];
                if ($rules !== []) {
                    $entry['rules'] = array_map(fn ($r) => mb_substr($r, 0, 256), array_slice($rules, 0, self::MESSAGES_MAX));
                }
                $entries[] = $entry;
            }

            if ($entries !== []) {
                $state->validation[$component->getId()] = $entries;
            }
        });
    }
}
