<div class="uppercase text-center font-bold">
    {{ $row->purchaseItems->isEmpty() ? (app('redis')->exists($row->reference . ':quantity') ? format_amount(app('redis')->get($row->reference . ':quantity')) : format_amount(0)) : format_amount($row->purchaseItems->reduce(fn($total, $item) => $total + $item->quantity, 0)) }}
</div>