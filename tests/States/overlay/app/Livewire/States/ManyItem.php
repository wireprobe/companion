<?php

namespace App\Livewire\States;

use Livewire\Component;

class ManyItem extends Component
{
    public int $n = 0;

    public function render()
    {
        return <<<'HTML'
            <span>{{ $n }}</span>
            HTML;
    }
}
