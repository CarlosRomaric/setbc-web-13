<div class ="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700 uppercase text-center font-semibold"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:flex sm:flex-row-reverse"
    >
    <x-slot name="title">
        <span class="px-3 text-center">
            <h3 class="font-semibold"> Paiement de la transaction / Date d'echeance: {{ date("d/m/Y", strtotime($depotvente->due_date)) }}</h3>
            
           
        </span>
    </x-slot>

    <x-slot name="content">
            <div class="col-md-12">
                    <?php
                        $montantTotal =  $depotvente->purchase->purchaseItems->reduce(function ($total , $item){
                            return  $total + $item->amount;
                         });
                    ?>
                <span class="text-center">
                   <h2 class="font-semibold">
                   
                        Vous êtes sur le point de régler le producteur <b class="text-blue-800">{{ $depotvente->farmer->civility.' '.$depotvente->farmer->lastname.' '.$depotvente->farmer->firstname }}</b><br> 
                        Montant: <b class="text-red-500">{{ format_amount($montantTotal)  }}</b> FCFA
                   </h2>
                    
                </span>
            </div>
    </x-slot>
    <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary bg-green-500"  wire:loading.attr="disabled" wire:click="save"   type="button">
                    <span wire:loading wire:target="save" class="custom-loader"> Chargement en cours ...</span>
                    <span wire:loading.remove>{{ __('Valider') }}</span>
                </button>
            </span>
            <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto">
                <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                {{ __('Annuler') }}
                </button>
            </span>
    </x-slot>

    </x-custom-modal>
</div>







