<div class="font-bold text-center uppercase">

    {{ $row->purchaseItems->isEmpty() ? format_amount(app('redis')->exists($row->reference . ':quantity') ? app('redis')->get($row->reference . ':quantity') : 0) : format_amount($row->purchaseItems->sum('weight')) }}
</div>

