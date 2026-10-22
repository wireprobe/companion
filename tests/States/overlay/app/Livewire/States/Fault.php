<?php

namespace App\Livewire\States;

use Illuminate\Support\Facades\DB;
use Livewire\Component;

class Fault extends Component
{
    public function mount(): void
    {
        DB::table('state_ships')->where('id', 1)->value('name');
    }

    public function render()
    {
        return <<<'HTML'
            <p>fault</p>
            HTML;
    }
}
