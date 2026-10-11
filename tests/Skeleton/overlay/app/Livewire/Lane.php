<?php

namespace App\Livewire;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/** The skeleton lanes' component: a repeated lookup, a lazy load in its template, an action that queries and fails validation. */
class Lane extends Component
{
    public string $email = '';

    public function mount(): void
    {
        foreach (range(1, 3) as $i) {
            DB::table('lane_items')->where('name', 'first')->value('id');
        }
    }

    public function work(): void
    {
        User::query()->count();
        $this->validate(['email' => 'required|email']);
    }

    public function render()
    {
        return view('livewire.lane', ['items' => DB::table('lane_items')->get()]);
    }
}
