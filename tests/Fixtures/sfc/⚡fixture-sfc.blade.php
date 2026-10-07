<?php

use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Wireprobe\Companion\Tests\Fixtures\Queries\Ship;

new class extends Component
{
    public string $locale = '';

    public function mount(): void
    {
        $this->locale = (string) DB::table('settings')->where('key', 'locale')->value('value');
    }
};
?>

<div>
    {{-- the template's own lazy load --}}
    @foreach (Ship::query()->limit(2)->get() as $ship)
        <span>{{ $ship->crews->count() }}</span>
    @endforeach
</div>
