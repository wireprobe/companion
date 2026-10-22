<?php

namespace App\Livewire\States;

use Livewire\Component;

/** Two children running the same 22 shapes: more cross-component entries than the payload lists. */
class CappedBoard extends Component
{
    public function render()
    {
        return view('livewire.states.capped-board');
    }
}
