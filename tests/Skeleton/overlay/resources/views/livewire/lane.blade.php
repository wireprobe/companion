<div>
    @foreach ($items as $item)
        <p>{{ $item->name }}: {{ \Illuminate\Support\Facades\DB::table('lane_items')->where('id', $item->id)->value('name') }}</p>
    @endforeach
</div>
