<div>
    @foreach ($ids as $id)
        <livewire:states.across-ship :ship-id="$id" :key="'ship-'.$id" />
    @endforeach
</div>
