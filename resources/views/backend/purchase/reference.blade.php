<div class="flex flex-col">
    <div class="text-md font-bold">{{ "{$row->reference}" }}</div>
    <div class="text-md">{{ date('d-m-Y H:i:s',strtotime($row->created_at)) }}</div>
</div>
