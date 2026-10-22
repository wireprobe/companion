<?php

namespace App\Livewire\States;

use App\Jobs\StateJob;
use App\Mail\StateMail;
use App\Models\User;
use App\Notifications\StateNotice;
use Illuminate\Support\Facades\Mail;
use Livewire\Component;

/**
 * Saving dispatches a job, sends a mail and a notification, then fails validation on
 * more fields than the payload lists — including a rule whose message quotes another
 * field's submitted value (required_if).
 */
class Form extends Component
{
    public string $kind = '';

    public string $cargoCode = '';

    /** @var array<string, string> */
    public array $manifest = [];

    public function save(): void
    {
        StateJob::dispatch();
        Mail::to('master@harbor.test')->send(new StateMail);
        User::query()->first()?->notify(new StateNotice);

        $rules = ['kind' => 'required|in:cargo,passenger', 'cargoCode' => 'required_if:kind,cargo'];
        foreach (range(1, 45) as $i) {
            $rules["manifest.line{$i}"] = 'required|string|min:3';
        }
        $this->validate($rules);
    }

    public function render()
    {
        return <<<'HTML'
            <form wire:submit="save"><input wire:model="kind"><button>save</button></form>
            HTML;
    }
}
