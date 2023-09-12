<div class="flex flex-row">
    <?php 
        $date_jour = now()->format('d-m-Y');
    ?>
    @if(strtotime($date_jour) >= strtotime($row->due_date))
        @if(!empty($nameOne))
            <button class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'depot-vente.paiement-depot-vente', {{ json_encode(['depotvente'=> $row->id]) }} )">
                <span class="inline-block bg-white btn-red hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-red-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameOne }} <i class="fa fa-money-bill"></i> </span>
            </button>
            <!-- <button class="flex items-center text-center my-2 mx-1" wire:click="paiementDepotVente">
                <span class="inline-block bg-white btn-red hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-red-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameOne }} <i class="fa fa-money-bill"></i> </span>
            </button> -->
        @endif
    @else
        @if(!empty($nameOne))
            <a class="flex items-center text-center my-2 mx-1 " onclick="Livewire.emit('openModal', 'depot-vente.paiement-depot-vente', {{ json_encode(['depotvente'=> $row->id]) }} )">
                <span class="inline-block bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameOne }} <i class="fa fa-money-bill"></i> </span>
            </a>
        @endif
    @endif
  

</div>