<?php

namespace App\Livewire\States;

use Illuminate\Support\Facades\DB;
use Livewire\Component;

class CappedChild extends Component
{
    public function mount(): void
    {
        foreach (range(1, 22) as $k) {
            DB::select("select {$k} as probe");
        }
    }

    public function render()
    {
        return <<<'HTML'
            <p>capped child</p>
            HTML;
    }
}
