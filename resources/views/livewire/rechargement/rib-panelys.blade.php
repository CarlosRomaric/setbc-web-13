<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ __('Obtenir Le RIB d\'une Banque') }}</span>
        </x-slot>

        <x-slot name="content">
            <div class="rechargement grid gap-4 sm:grid-cols-2 sm:gap-6">

                <div class="w-full px-3 mb-6 md:mb-0" >
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="title">
                       Liste des Banques 
                      
                    </label>
                   
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                       
                    <select name="choiceBank" id="" wire:change="updateChoiceBank($event.target.value)" class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('rechargement.bank') ? ' border-red-500' : '' }}">
                        <option value=" ">Choississez la banque</option>
                        
                            @foreach ($banks as $bank)
                                <option value="{{ $bank->name }}">{{ $bank->name }}</option>
                            @endforeach  
                       
                    </select>
                    
                    
                </div>
            </div>
            
            <div class="w-full px-3 mb-6 md:mb-0">
                <br>
               @switch($rib)
                       @case('SGCI')
                            <a href="{{ asset('docs/RIB_CC_PANELYS_SGCI.pdf') }}" target="_blank" class="btn-primary me-2 mx-2">Télécharger le RIB </a>
                       @break
                       @case('NSIA')
                            <a  href="{{ asset('docs/RIB_CPTE_PANELYS_NSIA.pdf') }}" target="_blank" class="btn-primary me-2 mx-2">Télécharger le RIB </a>
                       @break
                       @case('ECOBANK')
                            <a  href="{{ asset('docs/RIB_CC_PANELYS_ECOBANK.pdf') }}" target="_blank" class="btn-primary me-2 mx-2">Télécharger le RIB </a>
                       @break
                       @case('BNI')
                            <a  href="{{ asset('docs/RIB_CC_PANELYS_BNI.pdf') }}" target="_blank" class="btn-primary me-2 mx-2">Télécharger le RIB </a>
                       @break
                       @case('BACI')
                            <a  href="{{ asset('docs/RIB_CC_PANELYS_BACI.pdf') }}" target="_blank" class="btn-primary me-2 mx-2">Télécharger le RIB </a>
                       @break
               
                   @default
                       
               @endswitch
                
            </div>
           
                
        </x-slot>
		
        <x-slot name="buttons">
           
            <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto">
                <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                {{ __('Fermer') }}
                </button>
            </span> 
        </x-slot>

    </x-custom-modal>
</div>