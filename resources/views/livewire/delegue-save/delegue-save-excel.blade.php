
<div class ="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700 uppercase text-center font-semibold"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:flex flex-row-reverse"
    >
    <x-slot name="title">
        <span class="px-3 align-middle">

             @if(auth()->user()->agribusiness && str_starts_with(auth()->user()->agribusiness->reference ?? '', 'SC'))

                             <h1 class="font-semibold"> Exporter la liste des  demande de création délégués</h1>
                        @else
                             @if(in_array(auth()->user()->type, ['AUTRES', 'DELEGATION', 'CONSEIL']))
                               <h1 class="font-semibold"> Exporter la liste des demandes de création délégué / Pisteur </h1>
                            @else
                               <h1 class="font-semibold"> Exporter la liste des  demandes de création pisteur </h1>
                            @endif
                        @endif
        </span>
    </x-slot>

    <x-slot name="content">
        <div class="w-full px-3 mb-6 md:mb-0">
            <label class="block mb-2 text-xs font-bold tracking-wide text-gray-700 uppercase" for="email">
                Email
            </label>
            <input
                class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('email') ? ' border-red-500' : '' }} rounded
                        py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                wire:model.lazy="email"
                name="lastname" id="email" type="email" placeholder="Entrez votre email">
            @error('email')
                <p class="text-sm text-red-500">{{ $message }}</p>
            @enderror
            {{-- ⚠️ Le refus posé par exportSelected() (Concerns\ValidatesExportEmail) vit dans
                 $emailError, pas dans le sac d'erreurs : @error ne l'affiche pas. Sans ces
                 lignes, seule l'alerte SweetAlert prévenait — invisible si son CDN est bloqué. --}}
            @if($emailError)
                <p class="text-sm text-red-500">{{ $emailError }}</p>
            @endif
        </div>

        <div class="w-full px-3 mb-6 md:mb-0">
            <label class="block mb-2 text-xs font-bold tracking-wide text-gray-700 uppercase" for="startDate">
                Date de début
            </label>
            <input
                class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('startDate') ? ' border-red-500' : '' }} rounded
                        py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                wire:model.lazy="startDate"
                name="startDate" id="startDate" type="date">
            @error('startDate')
                <p class="text-sm text-red-500">{{ $message }}</p>
            @enderror
        </div>

        <div class="w-full px-3 mb-6 md:mb-0">
            <label class="block mb-2 text-xs font-bold tracking-wide text-gray-700 uppercase" for="endDate">
                Date de fin
            </label>
            <input
                class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('endDate') ? ' border-red-500' : '' }} rounded
                        py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                wire:model.lazy="endDate"
                name="endDate" id="endDate" type="date">
            @error('endDate')
                <p class="text-sm text-red-500">{{ $message }}</p>
            @enderror
        </div>

        @if($dateError)
        <div class="w-full px-3 mb-6 md:mb-0">
            <p class="text-sm text-red-500">{{ $dateError }}</p>
        </div>
        @endif
    </x-slot>
    <x-slot name="buttons">
       <div class="flex justify-between mt-4">


                <span class="flex w-full mt-3 rounded-md shadow-sm sm:mt-0 sm:w-auto">
                    <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                    {{ __('Annuler') }}
                    </button>
                </span>
                <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="bg-green-500 btn-primary"  wire:loading.attr="disabled" wire:click="exportSelected"  type="button">
                        <span wire:loading wire:target="exportSelected" class="custom-loader"> Chargement en cours ...</span>
                        <span wire:loading.remove>{{ __('Valider') }}</span>
                    </button>

                </span>


       </div>

    </x-slot>

    </x-custom-modal>
</div>








