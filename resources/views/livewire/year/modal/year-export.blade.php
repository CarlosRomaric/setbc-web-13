@if($isOpen)

<div class="fixed inset-0 flex items-center justify-center z-50">
            <div class="absolute inset-0 bg-black opacity-50"></div>
            <div class="relative bg-gray-100 p-8 rounded shadow-lg {{ ( isset($farmers) && $farmers->count() > 0) ? 'w-full h-full overflow-auto': 'w-1/2'}}">
                <!-- Modal content goes here -->
                <svg wire:click.prevent="$set('isOpen', false)"
                class="ml-auto w-6 h-6 text-gray-900 dark:text-gray-900 cursor-pointer fill-current" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 18 18">
                <path d="M14.53 4.53l-1.06-1.06L9 7.94 4.53 3.47 3.47 4.53 7.94 9l-4.47 4.47 1.06 1.06L9 10.06l4.47 4.47 1.06-1.06L10.06 9z" />
                </svg>
                <h2 class="text-2xl font-bold mb-4">Exporter la liste des campagnes</h2>
                <form wire:submit.prevent="export">
                        
                    <div class="flex gray-400 mb-6">
                        
                        <div class="w-full md:w-1/2 px-3 mb-6 md:mb-0">
                            <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="name">
                                Date de début
                            </label>
                            <input
                                type="date"
                                wire:model="dateDebut"
                                class="w-full rounded"
                            > 
                        
                            @error('dateDebut')
                                <p class="text-red-500 text-sm">{{ $message }}</p>
                            @enderror
                            
                        </div>
                        <div class="w-full md:w-1/2 px-3 mb-6 md:mb-0">
                            <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="location">
                              Date de Fin
                            </label>
                            <input
                                type="date"
                                wire:model="dateFin"  
                                class="w-full rounded"
                            >
                        
                            @error('dateFin')
                                <p class="text-red-500 text-sm">{{ $message }}</p>
                            @enderror
                            
                        </div>
                        
                     
                    </div>


                   
                    
                    <div class="flex justify-end mt-5">

                        <button type="submit" class="btn-primary">Enregistrer</button>
                        <button type="button" class="btn-cancel" wire:click="closeModal">Annuler</button>
                    </div>
                </form>

            </div>
        </div>

@endif