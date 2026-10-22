<?php

namespace App\Livewire\States;

use Livewire\Component;

/** A component that runs no query at all. */
class Quiet extends Component
{
    public string $greeting = 'nothing to report';

    public function render()
    {
        return <<<'HTML'
            <p>{{ $greeting }}</p>
            HTML;
    }
}
