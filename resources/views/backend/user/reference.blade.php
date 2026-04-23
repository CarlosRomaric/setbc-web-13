<div class="flex flex-row">
    <div class="flex flex-col px-4">
        @if(!$row->is_active)
         <div class="font-bold text-red-500 text-md">{{ $row->reference }}</div>
        @else
         <div class="font-bold text-md">{{ $row->reference }}</div>
        @endif
    </div>
</div>
