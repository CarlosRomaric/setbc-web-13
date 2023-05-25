<div class="flex flex-row">
    <div class="flex flex-col px-4">
        <div class="text-md font-bold">{{ "{$row->lastname} {$row->firstname}" }}</div>
        @if ($row->type == "ACHETEUR" || $row->type == "COOPERATIVE" || $row->type=="COOPERATIVE-SUPERVISEUR" || $row->type == "DELEGUE"   || $row->type == "PISTEUR")
            @if ($row->type == "ACHETEUR")
				<div class="text-md">{{ $row->phone }}</div>
                <div class="text-md">{{ $row->buyer ? ($row->buyer->name ?: "{$row->buyer->lastname} {$row->buyer->firstname}") : "" }}</div>
            @endif
            @if ($row->type == "COOPERATIVE" || $row->type=="COOPERATIVE-SUPERVISEUR")
				<div class="text-md">{{ $row->phone }}</div>
				
                <!-- <div class="text-md">{{ $row->agribusiness ? $row->agribusiness->sigle : "" }}</div> -->
            @endif
            @if ($row->type == "DELEGUE")
                <!-- <div class="text-md" style="font-size:12px">{{ $row->agribusiness ? $row->agribusiness->sigle : "" }}</div> -->
            @endif
            @if ($row->type == "PISTEUR")
                <div class="text-md">{{$row->buyer->type}}: {{ $row->buyer->name ?? $row->buyer->firstname.' '.$row->buyer->lastname }}</div>
            @endif
        @endif
    </div>
</div>
