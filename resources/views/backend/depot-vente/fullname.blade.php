<div class="flex flex-row">
    <div class="flex flex-col px-4">
   
        <div class="text-md font-bold">{{ "{$row->farmer->civility}. {$row->farmer->lastname}" }}</div>
        <div class="text-md">{{ $row->farmer->firstname }}</div>
        <div class="text-md">{{ $row->farmer->phone }}</div>
        <div class="py-2">
            <hr>
        </div>
    </div>
</div>
