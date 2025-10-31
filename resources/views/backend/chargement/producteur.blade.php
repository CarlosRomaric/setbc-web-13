<div class="grid grid-cols-1 gap-4 md:grid-cols-2 row">
      <div class="col col-md-6"> {{ $row->sealed->purchaseItem->first()->purchase->farmer->lastname.'  '.$row->sealed->purchaseItem->first()->purchase->farmer->firstname }}  </div>
      <div class="col col-md-6"> {{ $row->sealed->purchaseItem->first()->purchase->farmer->phone }} </div>
</div>
