<div class="flex flex-col">
    @if($row->user)
        <div class="text-md font-bold">{{$row->user->lastname}}</div>
        <div class="text-md">{{ $row->user->firstname }}</div>
    @endif
</div>