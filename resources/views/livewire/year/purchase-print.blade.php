
<div class ="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700 uppercase text-center font-semibold"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:flex flex-row-reverse"
    >
    <x-slot name="title">
        <span class="px-3 align-middle">
            <img src="{{ asset('assets/images/embleme_civ.png') }}" alt="banner" width="30" height="30">
            <h1 class="font-semibold"> Le Conseil du Café-Cacao</h1>
        </span>
    </x-slot>

    <x-slot name="content">
        <div class="w-full px-3 mb-6 md:mb-0">
            <p class="block   font-bold mb-3 tracking-wide text-gray-900 uppercase">
                Achat
                @if($purchase->origin=="ONLINE")
                    EN LIGNE
                @else
                    HORS LIGNE
                @endif
            </p>
            <p class="block   font-bold tracking-wide text-gray-900 uppercase" >
               Date : {{ date('d-m-Y', strtotime($purchase->created_at))}}
            </p>
            <p class="block mb-2  font-bold tracking-wide text-gray-900 uppercase" >
               Réf : {{ $purchase->reference }}
            </p>


            @if(!empty($purchase->depotventes->toArray()))
                <p class="block   font-bold tracking-wide text-gray-900 uppercase">
                    Staut du paiement: DEPOT VENTE
                </p>
                 <p class="block   font-bold tracking-wide text-gray-900 uppercase">
                    <?php
                        $depotVente = App\Models\Depotvente::where('purchase_id', $purchase->id)->first();
                    ?>
                    Date d'échéance: {{ date('d-m-Y', strtotime($depotVente->due_date)) }}
                </p>
            @else
                <p class="block   font-bold tracking-wide text-gray-900 uppercase">
                    Staut du paiement: {{ $purchase->status }}
                </p>
            @endif

            <p class="block   font-bold tracking-wide text-gray-900 uppercase">
                Produit: {{ $purchase->year->speculation->speculation_name }}
            </p>
            <p class="block   font-bold mb-2 tracking-wide text-gray-900 uppercase">
                Délégué: {{ $purchase->user->lastname }} {{ $purchase->user->firstname }}
            </p>

            <p class="block   font-bold tracking-wide text-gray-900 uppercase">
                Matricule: {{ $purchase->farmer->lastname }} {{ $purchase->farmer->firstname }}
            </p>
            <p class="block   font-bold tracking-wide text-gray-900 uppercase">
                Nom: {{ $purchase->farmer->lastname }}
            </p>
            <p class="block   font-bold tracking-wide mb-2 text-gray-900 uppercase">
                Prénoms: {{ $purchase->farmer->firstname }}
            </p>

            <p class="block   font-bold tracking-wide text-gray-900 uppercase">
                Montant à régler:  {{ format_amount($purchase->purchaseItems->reduce(function ($total, $item) {return $total + $item->amount;}, 0)) }} FCFA
            </p>
            <p class="block   font-bold tracking-wide text-gray-900 uppercase">
                Poids Total  {{ format_amount($purchase->purchaseItems->reduce(function ($total, $item) {return $total + $item->weight;}, 0)) }} Kg
            </p>

            <p class="block   font-bold tracking-wide text-gray-900 uppercase">
                Poids Net  {{ format_amount($purchase->purchaseItems->reduce(function ($total, $item) {return $total + $item->weight;}, 0)) - 1 }} Kg
            </p>

            <p class="block   font-bold tracking-wide text-gray-900 uppercase">
                Tare:  1.00 Kg
            </p>

            <p class="block   font-bold tracking-wide mb-3 text-gray-900 uppercase">
                Certification: {{ $purchase->certifications }}
            </p>

            <div class="block   font-bold tracking-wide mb-2 text-gray-900 uppercase">
                Scellé(s):
                 @foreach($purchase->purchaseItems as $item)
                    <p class="">{{ $item->code }} ({{ number_format($item->weight,2) }} kg)</p>
                 @endforeach
            </div>

        </div>

    </x-slot>
    <x-slot name="buttons">
       <div class="flex justify-between mt-4">

                <span class="flex w-full mt-3 rounded-md shadow-sm sm:mt-0 sm:w-auto">
                    <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                    {{ __('Annuler') }}
                    </button>
                </span>
                <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="bg-green-500 btn-primary"  wire:loading.attr="disabled" wire:click="printReceipt"  type="button">
                        <span wire:loading wire:target="printReceipt" class="custom-loader"> Chargement en cours ...</span>
                        <span wire:loading.remove>{{ __('Imprimer') }}</span>
                    </button>
                </span>

       </div>

    </x-slot>

    </x-custom-modal>
</div>








