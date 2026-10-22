<?php

namespace App\Livewire\States;

use Illuminate\Support\Facades\DB;
use Livewire\Component;

/** A binding past the binding length, more bindings than a variant lists, and a statement past the SQL length. */
class Clipped extends Component
{
    public function mount(): void
    {
        DB::table('state_ships')->where('name', str_repeat('long value ', 100))->value('id');
        DB::table('state_ships')->whereIn('id', range(1, 1500))->count();
    }

    public function render()
    {
        return <<<'HTML'
            <p>clipped</p>
            HTML;
    }
}
