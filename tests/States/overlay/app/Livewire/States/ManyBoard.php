<?php

namespace App\Livewire\States;

use Livewire\Component;

/** More components in one request than the payload lists. */
class ManyBoard extends Component
{
    public function render()
    {
        return view('livewire.states.many-board', ['items' => range(1, 85)]);
    }
}
