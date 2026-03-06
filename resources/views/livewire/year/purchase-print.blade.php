<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 bg-customPrimary-light  text-white text-center"
        contentClasses="relative p-4"
        footerClasses="px-4 py-3 flex justify-between bg-gray-50"
    >
        <x-slot name="title">
            <div class="flex items-center justify-center space-x-2">
                <img src="{{ asset('assets/images/embleme_civ.png') }}" alt="Logo" class="w-8 h-8 filter brightness-0 invert">
                <h1 class="text-lg font-semibold">Le Conseil du Café-Cacao</h1>
            </div>
        </x-slot>

        <x-slot name="content">
            <div class="space-y-4">
                <!-- Section Transaction -->
                <div class="pb-3 border-b border-gray-200">
                    <h2 class="mb-2 text-xs font-bold tracking-wider text-green-800 uppercase">Transaction</h2>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="font-medium text-gray-600">Type d'achat</p>
                            <p class="font-semibold">
                                @if($purchase->origin=="ONLINE") EN LIGNE @else HORS LIGNE @endif
                            </p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Référence</p>
                            <p class="font-semibold">{{ $purchase->reference }}</p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Date</p>
                            <p class="font-semibold">{{ date('d/m/Y H:i', strtotime($purchase->created_at)) }}</p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Statut</p>
                            <p class="font-semibold">
                                @if(!empty($purchase->depotventes->toArray()))
                                    DÉPÔT-VENTE
                                @else
                                    {{ $purchase->status }}
                                @endif
                            </p>
                        </div>
                        @if(!empty($purchase->depotventes->toArray()))
                        <?php $depotVente = $purchase->depotventes->first(); ?>
                        <div>
                            <p class="font-medium text-gray-600">Échéance</p>
                            <p class="font-semibold">{{ date('d/m/Y', strtotime($depotVente->due_date)) }}</p>
                        </div>
                        @endif
                    </div>
                </div>

                <!-- Section Produit -->
                <div class="pb-3 border-b border-gray-200">
                    <h2 class="mb-2 text-xs font-bold tracking-wider text-green-800 uppercase">Produit</h2>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="font-medium text-gray-600">Type</p>
                            <p class="font-semibold">{{ $purchase->year->speculation->speculation_name }}</p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Certification</p>
                            <p class="font-semibold">{{ $purchase->certifications }}</p>
                        </div>
                    </div>
                </div>

                <!-- Section Participants -->
                <div class="pb-3 border-b border-gray-200">
                    <h2 class="mb-2 text-xs font-bold tracking-wider text-green-800 uppercase">Participants</h2>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="font-medium text-gray-600">Délégué</p>
                            <p class="font-semibold">{{ $purchase->user->lastname }} {{ $purchase->user->firstname }}</p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Producteur</p>
                            <p class="font-semibold">{{ $purchase->farmer->lastname }} {{ $purchase->farmer->firstname }}</p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Matricule</p>
                            <p class="font-semibold">{{ $purchase->farmer->reference }}</p>
                        </div>
                    </div>
                </div>

                <!-- Section Détails -->
                <div class="pb-3 border-b border-gray-200">
                    <h2 class="mb-2 text-xs font-bold tracking-wider text-green-800 uppercase">Détails</h2>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="font-medium text-gray-600">Montant</p>
                            <p class="font-semibold text-red-600">{{ format_amount($purchase->purchaseItems->sum('amount')) }} FCFA</p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Poids total</p>
                            <p class="font-semibold">{{ format_amount($purchase->purchaseItems->sum('weight')) + $purchase->purchaseItems->count() }} kg</p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Poids net</p>
                            <p class="font-semibold">{{ format_amount($purchase->purchaseItems->sum('weight')) }} kg</p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Tare</p>
                            <p class="font-semibold">{{ $purchase->purchaseItems->count() }} kg</p>
                        </div>
                    </div>
                </div>

                <!-- Section Scellés -->
                <div>
                    <h2 class="mb-2 text-xs font-bold tracking-wider text-green-800 uppercase">Scellés</h2>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach($purchase->purchaseItems as $item)
                        <div class="p-2 text-xs border-l-2 border-green-600 rounded bg-gray-50">
                            {{ $item->code }} ({{ number_format($item->weight,2) }} kg)
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </x-slot>

        <x-slot name="buttons">
            <div class="flex justify-between w-full">
                <button
                    class="px-4 py-2 font-medium text-gray-800 transition bg-gray-300 rounded-md hover:bg-gray-400"
                    wire:click="$emit('closeModal')"
                    type="button"
                >
                    Annuler
                </button>
                <button
                    class="flex items-center px-4 py-2 font-medium text-white transition rounded-md bg-customPrimary-light"
                    wire:loading.attr="disabled"
                    wire:click="printReceipt"
                    type="button"
                >
                    <span wire:loading wire:target="printReceipt" class="mr-2 animate-spin">↻</span>
                    <span wire:loading.remove>Imprimer</span>
                    <span wire:loading wire:target="printReceipt">Génération...</span>
                </button>
            </div>
        </x-slot>
    </x-custom-modal>
</div>
