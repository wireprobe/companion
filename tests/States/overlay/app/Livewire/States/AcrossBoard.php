<?php

namespace App\Livewire\States;

use Livewire\Component;

/** A parent that mounts twenty children, each loading its own ship: an N+1 no single row shows. */
class AcrossBoard extends Component
{
    public function render()
    {
        return view('livewire.states.across-board', ['ids' => range(1, 20)]);
    }
}
