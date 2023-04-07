<div class="flex flex-row">
    {{--@if ($row->farmer && $row->farmer->picture)
        <div>
            <img class="w-24 h-24 rounded-full" src="{{ asset("storage/{$row->farmer->picture}") }}" alt="Photo du producteur">
        </div>
    @endif--}}
    <div class="flex flex-col px-4">
        <div class="text-md font-bold">{{$row->farmer->lastname}}</div>
        <div class="text-md">{{ $row->farmer->firstname }}</div>
        <div class="text-md">{{ $row->farmer->phone }}</div>
    	@if(auth()->user()->isAdmin())
            <div class="py-2">
                <hr>
            </div>
            @if ($row->farmer->agribusiness_id)
                <div class="text-md">COOPERATIVE</div>
                <div class="text-md">{{ $row->farmer->agribusiness ? $row->farmer->agribusiness->sigle : "" }}</div>
            @endif
            @if ($row->farmer->buyer_id)
                <div class="text-md">ACHETEUR</div>
                <div class="text-md">{{ $row->farmer->buyer ? ($row->farmer->buyer->name ?: "{$row->farmer->buyer->lastname} {$row->farmer->buyer->firstname}") : "" }}</div>
            @endif
        @endif
    </div>
</div>
