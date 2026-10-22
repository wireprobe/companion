<?php

namespace App\Livewire\States;

use Illuminate\Support\Facades\DB;
use Livewire\Component;

/** More statement shapes in one component than the payload lists. */
class Rows extends Component
{
    public function mount(): void
    {
        foreach (range(1, 85) as $k) {
            DB::select("select {$k} as shape");
        }
    }

    public function render()
    {
        return <<<'HTML'
            <p>rows</p>
            HTML;
    }
}
