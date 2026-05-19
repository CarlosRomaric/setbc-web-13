<div class="w-full">
    <!-- Section Filtres Multi-Critères -->
    <div class="flex flex-col md:flex-row mb-5 gap-4">
        
        <!-- Filtre Date de début -->
        <div class="w-full md:w-1/4">
            <label for="startDate" class="block text-sm font-semibold text-gray-700 mb-1">
                Date de début
            </label>
            <input 
                type="date" 
                id="startDate"
                wire:model.live="startDate" 
                class="w-full rounded border-gray-300 focus:border-primary focus:ring focus:ring-primary-light"
            />
        </div>
        
        <!-- Filtre Date de fin -->
        <div class="w-full md:w-1/4">
            <label for="endDate" class="block text-sm font-semibold text-gray-700 mb-1">
                Date de fin
            </label>
            <input 
                type="date" 
                id="endDate"
                wire:model.live="endDate" 
                class="w-full rounded border-gray-300 focus:border-primary focus:ring focus:ring-primary-light"
            />
        </div>
        
        <!-- Filtre Type d'achat -->
        <div class="w-full md:w-1/4">
            <label for="selectedTypePurchase" class="block text-sm font-semibold text-gray-700 mb-1">
                Type d'achat
            </label>
            <select 
                id="selectedTypePurchase"
                wire:model.live="selectedTypePurchase"
                class="w-full rounded border-gray-300 focus:border-primary focus:ring focus:ring-primary-light"
            >
                <option value="TOUT">TOUT</option>
                <option value="VENTE DIRECTE">VENTE DIRECTE</option>
                <option value="DEPOT VENTE">DÉPÔT VENTE</option>
                <option value="PAIEMENT EN ATTENTE">PAIEMENT EN ATTENTE</option>
                <option value="PAIEMENT EFFECTUÉ">PAIEMENT EFFECTUÉ</option>
                <option value="PAIEMENT NON EFFECTUÉ">PAIEMENT NON EFFECTUÉ</option>
            </select>
        </div>
        
        <!-- Bouton Exporter -->
        <div class="w-full md:w-auto mt-7">
            <button 
                wire:click="exportSelected"
                wire:loading.attr="disabled"
                class="flex items-center"
            >
                <span class="bg-white btn-primary hover:bg-gray-100 hover:border-primary hover:border-2 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                    <i class="fas fa-file-excel mr-2"></i> Exporter
                </span>
            </button>
        </div>
    </div>

    <!-- Indicateur de chargement -->
    <div wire:loading class="fixed inset-0 bg-gray-500 bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white p-6 rounded-lg shadow-xl">
            <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-primary mx-auto"></div>
            <p class="mt-4 text-gray-700 font-semibold">Chargement en cours...</p>
        </div>
    </div>
</div>
