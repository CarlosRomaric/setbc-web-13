<div>
    <div>
        <div class="grid gap-4 sm:grid-cols-3 sm:gap-6 my-5">
            <div class="w-full px-3 mb-6 md:mb-0" >
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="date_debut">
                Date de début
                </label>
                <input 
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('date_debut') ? ' border-red-500' : '' }} rounded
                            py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                    wire:model="date_debut"  
                    type="date" placeholder="Entrez la date de debut" >
                @error('date_debut')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                @enderror
            </div>
            <div class="w-full px-3 mb-6 md:mb-0" >
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="date_debut">
                Date de fin
                </label>
                <input 
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('date_fin') ? ' border-red-500' : '' }} rounded
                            py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                    wire:model="date_fin"  
                    type="date" placeholder="Entrez la date de fin" >
                @error('date_fin')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                @enderror
            </div>
            <div class="w-full px-3 mb-6 md:mb-0">
                <button class="btn btn-primary mt-7" wire:click="exportSelected">Exporter</button>
            </div>
        </div>
    </div>
</div>
