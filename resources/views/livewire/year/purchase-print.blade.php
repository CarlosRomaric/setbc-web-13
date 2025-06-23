<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 bg-customPrimary-light  text-white text-center"
        contentClasses="relative p-4"
        footerClasses="px-4 py-3 flex justify-between bg-gray-50"
    >
        <x-slot name="title">
            <div class="flex items-center justify-center space-x-2">
                <img src="{{ asset('assets/images/embleme_civ.png') }}" alt="Logo" class="h-8 w-8 filter brightness-0 invert">
                <h1 class="text-lg font-semibold">Le Conseil du Café-Cacao</h1>
            </div>
        </x-slot>

        <x-slot name="content">
            <div class="space-y-4">
                <!-- Section Transaction -->
                <div class="border-b border-gray-200 pb-3">
                    <h2 class="text-xs font-bold text-green-800 uppercase tracking-wider mb-2">Transaction</h2>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="text-gray-600 font-medium">Type d'achat</p>
                            <p class="font-semibold">
                                @if($purchase->origin=="ONLINE") EN LIGNE @else HORS LIGNE @endif
                            </p>
                        </div>
                        <div>
                            <p class="text-gray-600 font-medium">Référence</p>
                            <p class="font-semibold">{{ $purchase->reference }}</p>
                        </div>
                        <div>
                            <p class="text-gray-600 font-medium">Date</p>
                            <p class="font-semibold">{{ date('d/m/Y H:i', strtotime($purchase->created_at)) }}</p>
                        </div>
                        <div>
                            <p class="text-gray-600 font-medium">Statut</p>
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
                            <p class="text-gray-600 font-medium">Échéance</p>
                            <p class="font-semibold">{{ date('d/m/Y', strtotime($depotVente->due_date)) }}</p>
                        </div>
                        @endif
                    </div>
                </div>

                <!-- Section Produit -->
                <div class="border-b border-gray-200 pb-3">
                    <h2 class="text-xs font-bold text-green-800 uppercase tracking-wider mb-2">Produit</h2>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="text-gray-600 font-medium">Type</p>
                            <p class="font-semibold">{{ $purchase->year->speculation->speculation_name }}</p>
                        </div>
                        <div>
                            <p class="text-gray-600 font-medium">Certification</p>
                            <p class="font-semibold">{{ $purchase->certifications }}</p>
                        </div>
                    </div>
                </div>

                <!-- Section Participants -->
                <div class="border-b border-gray-200 pb-3">
                    <h2 class="text-xs font-bold text-green-800 uppercase tracking-wider mb-2">Participants</h2>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="text-gray-600 font-medium">Délégué</p>
                            <p class="font-semibold">{{ $purchase->user->lastname }} {{ $purchase->user->firstname }}</p>
                        </div>
                        <div>
                            <p class="text-gray-600 font-medium">Producteur</p>
                            <p class="font-semibold">{{ $purchase->farmer->lastname }} {{ $purchase->farmer->firstname }}</p>
                        </div>
                        <div>
                            <p class="text-gray-600 font-medium">Matricule</p>
                            <p class="font-semibold">{{ $purchase->farmer->reference }}</p>
                        </div>
                    </div>
                </div>

                <!-- Section Détails -->
                <div class="border-b border-gray-200 pb-3">
                    <h2 class="text-xs font-bold text-green-800 uppercase tracking-wider mb-2">Détails</h2>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="text-gray-600 font-medium">Montant</p>
                            <p class="font-semibold text-red-600">{{ format_amount($purchase->purchaseItems->sum('amount')) }} FCFA</p>
                        </div>
                        <div>
                            <p class="text-gray-600 font-medium">Poids total</p>
                            <p class="font-semibold">{{ format_amount($purchase->purchaseItems->sum('weight')) }} kg</p>
                        </div>
                        <div>
                            <p class="text-gray-600 font-medium">Poids net</p>
                            <p class="font-semibold">{{ format_amount($purchase->purchaseItems->sum('weight') - 1) }} kg</p>
                        </div>
                        <div>
                            <p class="text-gray-600 font-medium">Tare</p>
                            <p class="font-semibold">1.00 kg</p>
                        </div>
                    </div>
                </div>

                <!-- Section Scellés -->
                <div>
                    <h2 class="text-xs font-bold text-green-800 uppercase tracking-wider mb-2">Scellés</h2>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach($purchase->purchaseItems as $item)
                        <div class="bg-gray-50 p-2 rounded border-l-2 border-green-600 text-xs">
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
                    class="px-4 py-2 bg-gray-300 hover:bg-gray-400 rounded-md text-gray-800 font-medium transition"
                    wire:click="$emit('closeModal')"
                    type="button"
                >
                    Annuler
                </button>
                <button
                    class="px-4 py-2 bg-customPrimary-light rounded-md text-white font-medium transition flex items-center"
                    wire:loading.attr="disabled"
                    wire:click="printReceipt"
                    type="button"
                >
                    <span wire:loading wire:target="printReceipt" class="animate-spin mr-2">↻</span>
                    <span wire:loading.remove>Imprimer</span>
                    <span wire:loading wire:target="printReceipt">Génération...</span>
                </button>
            </div>
        </x-slot>
    </x-custom-modal>
</div>
