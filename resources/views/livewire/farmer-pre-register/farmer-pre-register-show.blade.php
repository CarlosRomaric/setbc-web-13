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
                <div class="pb-3 border-b border-gray-200">
                    <h2 class="mb-2 text-xs font-bold tracking-wider text-green-800 uppercase">Identité</h2>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="font-medium text-gray-600">Numéro de pièce d'identité</p>
                            <p class="font-semibold">{{ $farmer->numPieceIdentite ?? 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Matricule</p>
                            <p class="font-semibold">{{ $farmer->identifier ?? 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Nom</p>
                            <p class="font-semibold">{{ $farmer->lastname ?? 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Prénoms</p>
                            <p class="font-semibold">{{ $farmer->firstname ?? 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Date de naissance</p>
                            <p class="font-semibold">{{ $farmer->birthday ? date('d/m/Y', strtotime($farmer->birthday)) : 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Lieu de naissance</p>
                            <p class="font-semibold">{{ $farmer->birth_place ?? 'N/A' }}</p>
                        </div>
                    </div>
                </div>

                <!-- Section Contact -->
                <div class="pb-3 border-b border-gray-200">
                    <h2 class="mb-2 text-xs font-bold tracking-wider text-green-800 uppercase">Contact & Localisation</h2>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="font-medium text-gray-600">Téléphone principal</p>
                            <p class="font-semibold">{{ implode(' ', str_split($farmer->phone, 2)) ?? 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Téléphone secondaire</p>
                            <p class="font-semibold">{{ implode(' ', str_split($farmer->other_phone, 2)) ?? 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Lieu de résidence</p>
                            <p class="font-semibold">{{ $farmer->residence ?? 'N/A' }}</p>
                        </div>


                        <div>
                            <p class="font-medium text-gray-600">Délégation Régionale</p>
                            <p class="font-semibold">{{ $farmer->agribusiness->delegation->delegation_name ?? 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Département</p>
                            <p class="font-semibold">{{ $farmer->departement ?? 'N/A' }}</p>
                        </div>
                    </div>
                </div>
                 <!-- Section Pièce d'identité -->
                <div class="pb-3 border-b border-gray-200">
                    <h2 class="mb-2 text-xs font-bold tracking-wider text-green-800 uppercase">Pièce d'identité</h2>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="font-medium text-gray-600">Numéro</p>
                            <p class="font-semibold">{{ $farmer->numPieceIdentite ?? 'Non renseigné' }}</p>
                        </div>
                    </div>
                </div>
                <!-- Section Agribusiness -->
                <div class="">
                    <h2 class="mb-2 text-xs font-bold tracking-wider text-green-800 uppercase">Coopérative</h2>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="font-medium text-gray-600">Nom de la coopérative</p>
                            <p class="font-semibold">{{ $farmer->agribusiness->name ?? 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="font-medium text-gray-600">Délégué</p>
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
                    class="px-4 py-2 font-medium text-gray-800 transition bg-gray-300 rounded-md hover:bg-gray-400"
                    wire:click="$emit('closeModal')"
                    type="button"
                >
                    Fermer
                </button>

            </div>
        </x-slot>
    </x-custom-modal>
</div>
