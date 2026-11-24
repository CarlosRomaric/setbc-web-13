<div class="flex flex-row">
    <?php
        $date_jour = now()->format('d-m-Y');
        //$date_jour = date('Y-m-d', strtotime('2023-09-17'));
        $nbreJ7= 7;
        $nbreJ15= 15;
        $dateAlertJ15 = date('Y-m-d', strtotime($row->due_date.'-'.$nbreJ15.'days'));
        $dateAlertJ7 = date('Y-m-d', strtotime($row->due_date.'-'.$nbreJ7.'days'));

        $montantTotal =  $row->purchase->purchaseItems->reduce(function ($total , $item){
            return  $total + $item->amount;
         });
    ?>

 {{-- Achat déjà PAYE (réglé par un autre chemin) : plus de bouton de paiement. --}}
 @if($row->status=="0" && optional($row->purchase)->status !== 'PAYE')
    @if(strtotime($date_jour) < strtotime($dateAlertJ15))
        <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'depot-vente.paiement-depot-vente', {{ json_encode(['depotvente'=> $row->id]) }} )">
            <button class="inline-block px-6 bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameOne }} <i class="fa fa-money-bill"></i> </button>
        </a>

        <!-- <a class="flex items-center text-center my-2 mx-1" onclick="sweet_confirm_dp('Vous êtes sur le point de payer le producteur le producteur {{addslashes($row->farmer->civility)}} {{addslashes($row->farmer->lastname)}} {{addslashes($row->farmer->firstname)}} d\'un montant de {{addslashes(format_amount($montantTotal)) }} FCFA', '{{$linkOne}}')" class="flex items-center text-center my-2 mx-1 btn" style="cursor:pointer">
            <button class="inline-block bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameOne }} <i class="fa fa-money-bill"></i> </button>
        </a> -->
    @elseif(strtotime($date_jour) < strtotime($dateAlertJ7))
        <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'depot-vente.paiement-depot-vente', {{ json_encode(['depotvente'=> $row->id]) }} )">
            <button class="inline-block bg-yellow-500 hover:bg-yellow-600 text-white font-semibold py-2 px-4 border border-yellow-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameOne }} <i class="fa fa-money-bill"></i> </button>
        </a>
    @else
        <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'depot-vente.paiement-depot-vente', {{ json_encode(['depotvente'=> $row->id]) }} )">
            <button class="inline-block bg-red-500 hover:bg-red-600 text-white font-semibold py-2 px-4 border border-red-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameOne }} <i class="fa fa-money-bill"></i> </button>
        </a>
    @endif
@endif

@if(isset($linkTwo) && !empty($linkTwo))
    <a class="flex items-center text-center my-2 mx-1" href="{{ $linkTwo }}">
        <button class="inline-block bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameTwo }} <i class="fa fa-eye"></i> </button>
    </a>
@endif

@if(isset($nameThree) && !empty($nameThree))

     <a href="#" class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'reclamation.reclamation-depot-vente', {{ json_encode(['depotventeId' => $row->id]) }})">
        <span class="bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
            {{ $nameThree }} <span class="fa fa-exclamation-circle"></span>
        </span>
    </a>
@endif
        <!-- <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'depot-vente.paiement-depot-vente', {{ json_encode(['depotvente'=> $row->id]) }} )">
            <span class="inline-block bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 border border-green-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameOne }} <i class="fa fa-money-bill"></i> </span>
        </a> -->
        <!-- <button class="flex items-center text-center my-2 mx-1" wire:click="paiementDepotVente">
            <span class="inline-block bg-white btn-red hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-red-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameOne }} <i class="fa fa-money-bill"></i> </span>
        </button> -->


</div>
