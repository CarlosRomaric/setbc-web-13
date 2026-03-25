<div class="w-full">
        <!-- <button class="flex items-center text-center my-2 mx-1" wire:click="create">
                <span class="bg-white btn-primary hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                   Exporter
                </span>
        </button> -->
    
        <div class="w-full gray-400 my-3">

                <div class="flex flex-col md:flex-row mb-5">
                    <div class="w-full  px-3 mb-6 md:mb-0">
                        <div class="mb-2">
                            <label for="" class="font-semibold end-6">Date de début</label>
                        </div>
                        
                        <div class="">
                            <input
                                type="date"
                                wire:model="dateDebut"
                                class="w-full rounded"
                            >   
                        </div>
                        
                        @if($errors->has('dateDebut'))
                            <p class="text-red-500 text-sm my-3">{{ $errors->first('dateDebut') }}</p>
                        @endif
                    </div>
                
                    <div class="w-full  px-3 mb-6 md:mb-0">
                        <div class="mb-2">
                            <label for="" class="font-semibold end-6">Date de fin</label>
                        </div>
                        
                        <div class="">
                            <input
                                type="date"
                                wire:model="dateFin"  
                                class="w-full rounded"
                            >
                        </div>
                        
                        @if($errors->has('dateFin'))
                            <p class="text-red-500 text-sm my-3">{{ $errors->first('dateFin') }}</p>
                        @endif
                    </div>
                    <div class="w-full">
                    <button class="flex items-center text-center mt-7 mx-1" wire:click="export">
                            <span class="bg-white btn-primary hover:bg-gray-100 hover:border-primary hover:border-2 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                            Exporter
                            </span>
                    </button>
                    </div>
                </div>
                
        </div>

</div>
