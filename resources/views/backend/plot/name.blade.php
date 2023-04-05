<div class="flex flex-row">
    <div class="flex flex-col px-4">
        <div class="text-md font-bold">{{ $row->farmer ? "{$row->farmer->lastname} {$row->farmer->firstname}" : "" }}</div>
        @if ($row->farmer && $row->farmer->agribusiness_id)
            <div class="text-md">COOPERATIVE</div>
            <div class="text-md">{{ $row->farmer->agribusiness ? $row->farmer->agribusiness->sigle : "" }}</div>
        @endif
        @if ($row->farmer && $row->buyer_id)
            <div class="text-md">ACHETEUR</div>
            <div class="text-md">{{ $row->farmer->buyer ? ($row->farmer->buyer->name ?: "{$row->farmer->buyer->lastname} {$row->farmer->buyer->firstname}") : "" }}</div>
        @endif
    </div>
</div>
