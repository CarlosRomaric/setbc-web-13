<div class="flex flex-row">
    <div class="flex flex-col px-">
        <div class="text-md font-bold">{{ $row->agribusiness->sigle ?? $row->buyer->name  ?? $row->buyer->firstname.' '.$row->buyer->lastname }}</div>
        @if ($row->agribusiness_id)
            <div class="text-md" style="font-size:12px">{{ $row->agribusiness->delegation->delegation_name ?? '' }} - {{ $row->agribusiness->city ?? '' }}</div>
        @endif
        @if ($row->buyer_id)
            <div class="text-md">{{ $row->buyer->address}}</div>
        @endif
    </div>
</div>
