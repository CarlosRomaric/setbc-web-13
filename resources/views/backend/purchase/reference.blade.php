<div class="flex flex-col">
    <div class="font-bold text-md">{{ "{$row->reference}" }}</div>
    <div class="text-md">{{ date('d-m-Y H:i:s',strtotime($row->created_at)) }}</div>
</div>
