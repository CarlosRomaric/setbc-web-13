<div class="flex flex-row">
    {{--@if ($row->picture)
        <div>
            <img class="w-20 h-24 rounded-full" src="{{ asset("storage/{$row->picture}") }}" alt="Photo du producteur">
        </div>
    @endif--}}
    <div class="flex flex-col px-4">
        <div class="text-md font-bold">{{ "{$row->civility}. {$row->lastname}" }}</div>
        <div class="text-md">{{ $row->firstname }}</div>
        <div class="text-md">{{ $row->phone }}</div>
        <div class="py-2">
            <hr>
        </div>
        @if ($row->agribusiness_id)
            <div class="text-md" style="font-size:12px">COOPERATIVE</div>
            <div class="text-md" style="font-size:12px">{{ $row->agribusiness ? $row->agribusiness->sigle : "" }}</div>
        @endif
        @if ($row->buyer_id)
            <div class="text-md" style="font-size:12px">ACHETEUR</div>
            <div class="text-md" style="font-size:12px">{{ $row->buyer ? ($row->buyer->name ?: "{$row->buyer->lastname} {$row->buyer->firstname}") : "" }}</div>
        @endif
    </div>
</div>
