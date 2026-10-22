<div>
    @foreach ($items as $item)
        <livewire:states.many-item :n="$item" :key="'item-'.$item" />
    @endforeach
</div>
