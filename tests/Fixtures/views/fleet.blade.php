<div>
    {{-- every ship's crew, lazily loaded: an N+1 in the template --}}
    @foreach ($ships as $ship)
        <p>{{ $ship->name }}: {{ $ship->crews->count() }}</p>
    @endforeach
    @foreach ($ships as $ship)
        <livewire:fixture-ship-card :ship-id="$ship->id" :key="'card-'.$ship->id" />
    @endforeach
</div>
