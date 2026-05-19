<div class="flex flex-row">

    <div class="flex flex-col">
        <div class="font-bold text-md">{{$row->farmer->lastname}}</div>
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
