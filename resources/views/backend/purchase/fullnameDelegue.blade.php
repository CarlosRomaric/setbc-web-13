<div class="flex flex-col">
    @if($row->user)
        <div class="font-bold text-md">{{$row->user->lastname}}</div>
        <div class="text-md">{{ $row->user->firstname }}</div>
        <div class="text-md">{{ $row->user->phone ? format_phone($row->user->phone) : '—' }}</div>
    @endif
</div>
