<div class="uppercase text-center font-bold">
        {{   $row->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->weight;
                    }, 0); }}
</div>