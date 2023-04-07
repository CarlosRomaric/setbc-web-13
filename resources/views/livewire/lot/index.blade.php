<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent())
            <a onclick="Livewire.emit('openModal', 'lot.create-lot')" class="btn-primary">Commander scellés  <i class="fa fa-barcode" ></i></a>
        @else
			@php //dd($data)
			@endphp
        	@if(count($data)>0)
           	 	<a onclick="no_seade('Votre demande du {{date('d-m-Y',strtotime($data[0]->created_at))}} est en cours de traitement... Veuillez patienter')" class="btn-primary" >Demande de scellés  <i class="fa fa-barcode" ></i></a>
        	@else
            	<a onclick="Livewire.emit('openModal', 'order.create-order')" class="btn-primary">Demande de scellés  <i class="fa fa-barcode" ></i></a>
        	@endif
        @endif
    </div>
    @livewire('lot.lot-table')
</div>
