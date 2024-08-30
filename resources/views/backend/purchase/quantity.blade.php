<div class="uppercase text-center font-bold">
    {{ $row->purchaseItems->isEmpty() ? format_amount(app('redis')->exists($row->reference . ':quantity') ? app('redis')->get($row->reference . ':quantity') : 0) : format_amount($row->purchaseItems->reduce(fn($total, $item) => $total + $item->weight, 0)) }}
</div>