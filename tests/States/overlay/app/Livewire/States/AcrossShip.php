<?php

namespace App\Livewire\States;

use App\Models\StateShip;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class AcrossShip extends Component
{
    public int $shipId;

    public string $name = '';

    public function mount(int $shipId): void
    {
        $this->shipId = $shipId;
        $this->name = (string) StateShip::find($shipId)?->name;
        DB::table('state_settings')->where('key', 'currency')->value('value');
    }

    public function render()
    {
        return view('livewire.states.across-ship');
    }
}
