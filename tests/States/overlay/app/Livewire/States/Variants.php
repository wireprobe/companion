<?php

namespace App\Livewire\States;

use Illuminate\Support\Facades\DB;
use Livewire\Component;

/** One select shape over 26 values (past the variants cap), the first value run three times more, and a repeated identical lookup. */
class Variants extends Component
{
    public int $refreshes = 0;

    public function mount(): void
    {
        foreach ([...range(1, 26), 1, 1, 1] as $id) {
            DB::table('state_ships')->where('id', $id)->value('name');
        }
        foreach (range(1, 3) as $i) {
            DB::table('state_settings')->where('key', 'currency')->value('value');
        }
    }

    public function refresh(): void
    {
        $this->refreshes++;
        foreach (range(1, 6) as $id) {
            DB::table('state_ships')->where('id', $id)->value('flag');
        }
    }

    public function render()
    {
        return view('livewire.states.variants', ['port' => DB::table('state_settings')->where('key', 'port')->value('value')]);
    }
}
