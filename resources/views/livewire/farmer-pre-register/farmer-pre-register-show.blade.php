<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 bg-customPrimary-light  text-white text-center"
        contentClasses="relative p-4"
        footerClasses="px-4 py-3 flex justify-between bg-gray-50"
    >
        <x-slot name="title">
            <div class="flex items-center justify-center space-x-2">

                <h1 class="text-lg font-semibold">Information du producteur</h1>
            </div>
        </x-slot>

        <x-slot name="content">
            <div class="space-y-4">
                 <!-- Section Identité -->
                <div class="border-b border-gray-200 pb-3">
                    <h2 class="text-xs font-bold text-green-800 uppercase tracking-wider mb-2">Identité</h2>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="text-gray-600 font-medium">Matricule</p>
                            <p class="font-semibold">{{ $farmer->identifier ?? 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="text-gray-600 font-medium">Nom</p>
                            <p class="font-semibold">{{ $farmer->lastname ?? 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="text-gray-600 font-medium">Prénoms</p>
                            <p class="font-semibold">{{ $farmer->firstname ?? 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="text-gray-600 font-medium">Date de naissance</p>
                            <p class="font-semibold">{{ $farmer->birthday ? date('d/m/Y', strtotime($farmer->birthday)) : 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="text-gray-600 font-medium">Lieu de naissance</p>
                            <p class="font-semibold">{{ $farmer->birth_place ?? 'N/A' }}</p>
                        </div>
                    </div>
                </div>

                <!-- Section Contact -->
                <div class="border-b border-gray-200 pb-3">
                    <h2 class="text-xs font-bold text-green-800 uppercase tracking-wider mb-2">Contact & Localisation</h2>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="text-gray-600 font-medium">Téléphone principal</p>
                            <p class="font-semibold">{{ implode(' ', str_split($farmer->phone, 2)) ?? 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="text-gray-600 font-medium">Téléphone secondaire</p>
                            <p class="font-semibold">{{ implode(' ', str_split($farmer->other_phone, 2)) ?? 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="text-gray-600 font-medium">Lieu de résidence</p>
                            <p class="font-semibold">{{ $farmer->residence ?? 'N/A' }}</p>
                        </div>


                        <div>
                            <p class="text-gray-600 font-medium">Délégation Régionale</p>
                            <p class="font-semibold">{{ $farmer->agribusiness->delegation->delegation_name ?? 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="text-gray-600 font-medium">Département</p>
                            <p class="font-semibold">{{ $farmer->departement ?? 'N/A' }}</p>
                        </div>
                    </div>
                </div>
                 <!-- Section Pièce d'identité -->
                <div class="border-b border-gray-200 pb-3">
                    <h2 class="text-xs font-bold text-green-800 uppercase tracking-wider mb-2">Pièce d'identité</h2>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="text-gray-600 font-medium">Numéro</p>
                            <p class="font-semibold">{{ $farmer->numPieceIdentite ?? 'Non renseigné' }}</p>
                        </div>
                    </div>
                </div>
                <!-- Section Agribusiness -->
                <div class="">
                    <h2 class="text-xs font-bold text-green-800 uppercase tracking-wider mb-2">Coopérative</h2>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="text-gray-600 font-medium">Nom de la coopérative</p>
                            <p class="font-semibold">{{ $farmer->agribusiness->name ?? 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="text-gray-600 font-medium">Délégué</p>
                            @php
                                 $lastSync = App\Models\FarmerSync::where('farmer_id', $farmer->id)
                                ->orderBy('synced_at', 'desc')
                                ->first();
                            @endphp
                            <p class="font-semibold">{{ $lastSync ? $lastSync->user->firstname . ' ' . $lastSync->user->lastname : 'N/A' }}</p>
                        </div>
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
                    Fermer
                </button>

            </div>
        </x-slot>
    </x-custom-modal>
</div>
