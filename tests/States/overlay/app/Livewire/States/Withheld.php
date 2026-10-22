<?php

namespace App\Livewire\States;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/** A table the application withholds, and the auth table's credential columns, read and written. */
class Withheld extends Component
{
    public function mount(): void
    {
        DB::table('state_secrets')->where('id', 1)->value('token');
        DB::table('users')->where('id', 1)->value('password');
        User::query()->whereKey(1)->update(['remember_token' => 'rotated-remember-token']);
        DB::table('users')->where('id', 1)->value('email');
    }

    public function render()
    {
        return <<<'HTML'
            <p>withheld</p>
            HTML;
    }
}
