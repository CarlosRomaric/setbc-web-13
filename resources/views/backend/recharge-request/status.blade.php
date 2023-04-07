<div class="">
	@if($row->status == 0)
    	<div class="text-blue-500">En attente</div>
    @endif
    @if($row->status == 1)
    	<div class="text-green-500">Validée</div>
    @endif
    @if($row->status == 3)
    	<div class="text-red-500">Refusée</div>
    @endif
</div>