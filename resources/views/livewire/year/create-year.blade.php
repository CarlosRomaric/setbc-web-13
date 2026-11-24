<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ __('Création d\'une campagne') }}</span>
        </x-slot>
        <x-slot name="content">
            <div class="grid gap-4 sm:grid-cols-2 sm:gap-6">
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="name">
                        Spéculation
                    </label>
                    <select
                        wire:model.lazy="year.speculation_id"
                        class="block appearance-none w-full bg-gray-200 border
                        text-gray-700 py-3 px-4 pr-8 rounded leading-tight focus:outline-none focus:bg-white
                            focus:border-gray-500 {{ $errors->has('speculation_id') ? ' border-red-500' : '' }}"
                        id="speculation_id" name="speculation_id">
                        <option value="">Sélectionner une spéculation</option>
                        @foreach($speculations as $speculation)
                           <option value="{{ $speculation->id }}">{{ $speculation->speculation_name }}</option>
                        @endforeach
                    </select>
                    @error('year.speculation_id')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="name">
                        Type de campagne
                    </label>
                    <select
                        wire:model.lazy="year.type"
                        class="block appearance-none w-full bg-gray-200 border
                        text-gray-700 py-3 px-4 pr-8 rounded leading-tight focus:outline-none focus:bg-white
                            focus:border-gray-500 {{ $errors->has('type') ? ' border-red-500' : '' }}"
                        id="type" name="type">
                        <option value="">Sélectionner un type</option>
                        <option>Campagne principale</option>
                        <option>Campagne intermédiaire</option>
                        <!-- <option>Petite campagne</option>
                        <option>Grande campagne</option> -->
                    </select>
                    @error('year.type')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <!-- <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="name">
                        Libellé
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('year.name') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="year.name"
                        name="name" id="name" type="text" placeholder="Libellé">
                    @error('year.name')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div> -->
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="year">
                       Date de création
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('year.year') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="year.year"
                        name="year" id="year" type="date" placeholder="" readonly>
                    @error('year.year')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div x-data="{ mask: '0000000000' }" x-init="IMask($refs.price, { mask })" class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="price">
                        Prix bord champ (F CFA)
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('year.price') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" min="500" autocomplete="off"
                        wire:model.lazy="year.price"
                        name="price" x-ref="price" type="number" placeholder="Prix bord champ">
                    @error('year.price')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div x-data="{ mask: '0000' }" x-init="IMask($refs.yield, { mask })" class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="yield">
                        Potentiel de production <small>(Kg/ha)</small>
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('year.yield') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="year.yield"
                        name="yield" x-ref="yield" type="text" maxlength="4" placeholder="Potentiel de production">
                    @error('year.yield')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div x-data="{ mask: '0000' }" x-init="IMask($refs.tare, { mask })" class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="tare">
                        tare <small>(Kg)</small>
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('year.tare') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="year.tare"
                        name="tare" x-ref="tare" type="text" maxlength="4" placeholder="tare">
                    @error('year.tare')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
              
                <div x-data="{ mask: '0000' }" x-init="IMask($refs.min_weight, { mask })" class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="min_weight">
                        Poids mini par pesée (KG)
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('year.min_weight') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="year.min_weight"
                        name="min_weight" x-ref="min_weight" type="text" maxlength="4" placeholder="Poids mini">
                    @error('year.min_weight')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div x-data="{ mask: '0000' }" x-init="IMask($refs.max_weight, { mask })" class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="max_weight">
                        Poids maxi par pesée (KG)
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('year.max_weight') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="year.max_weight"
                        name="max_weight" x-ref="max_weight" type="text" maxlength="4" placeholder="Poids max">
                    @error('year.max_weight')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
               
                {{-- <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="month_start_at">
                        Mois de debut de la campagne
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('year.month_start_at') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="year.month_start_at"
                        name="month_start_at" id="month_start_at" type="text" readonly >
                    @error('year.month_start_at')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div> --}}
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="year_start_at">
                        Date de debut
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('year.year_start_at') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="year.year_start_at"
                        name="year_start_at" id="year_start_at" type="date" min="{{ date('Y-m-d') }}" placeholder="" >
                    @error('year.year_start_at')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                
                {{-- <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="month_end_at">
                        Mois de fin de la campagne
                    </label>
                    <select
                        wire:model.lazy="year.month_end_at"
                        class="block appearance-none w-full bg-gray-200 border
                        text-gray-700 py-3 px-4 pr-8 rounded leading-tight focus:outline-none focus:bg-white
                            focus:border-gray-500 " wire:model.lazy="year.month_end_at"
                        name="month_end_at" id="month_end_at" type="text" placeholder="Année" >
                        <option value="">Séléctionner une année</option>
                        @foreach ($months as $month)
                            <option>{{$month}}</option>
                        @endforeach
                    </select>
                    @error('year.month_end_at')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div> --}}
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="year_end_at">
                        Date de fin 
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('year.year_end_at') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="year.year_end_at"
                        name="year_end_at" id="year_end_at" min="{{ date('Y-m-d') }}" max="{{ date('Y-m-d',strtotime($year->year_start_at.' +1 year')) }}" type="date" placeholder="">
                    @error('year.year_end_at')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div x-data="{ mask: '000' }" x-init="IMask($refs.push_percent, { mask })" class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="push_percent">
                       	<!-- Pourcentage a payé en monnaie électronique (Push) -->
                           Pourcentage ("%") à payer sur carte producteur
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('year.push_percent') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="year.push_percent"
                        name="push_percent" x-ref="push_percent" type="text" maxlength="4" placeholder="Pourcentage">
                    @error('year.push_percent')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div x-data="{ mask: '0000' }" x-init="IMask($refs.tolerance_max_chargement, { mask })" class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="tare">
                        Pourcentage de tolerance de chargement (min) <small>(%)</small>
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('year.tolerance_min_chargemennt') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="year.tolerance_min_chargement"
                        name="tolerance_min_chargement" x-ref="tolerance_min_chargement" type="text" maxlength="4" placeholder="Pourcentage de tolerance">
                    @error('year.tolerance_min_chargement')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div x-data="{ mask: '0000' }" x-init="IMask($refs.tolerance_max_chargement, { mask })" class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="tare">
                        Pourcentage de tolerance de chargement (max) <small>(%)</small>
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('year.tolerance_min_chargemennt') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="year.tolerance_max_chargement"
                        name="tolerance_max_chargement" x-ref="tolerance_max_chargement" type="text" maxlength="4" placeholder="Pourcentage de tolerance">
                    @error('year.tolerance_max_chargement')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="pending_payments_limit">
                        Limite de paiements en attente
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('year.pending_payments_limit') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="year.pending_payments_limit"
                        name="pending_payments_limit" id="pending_payments_limit" type="number" min="0" step="1" placeholder="Obligatoire (0 = aucun paiement en attente)" required>
                    @error('year.pending_payments_limit')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
            </div>
            
        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" class="btn-primary" wire:click="save"  type="button">
                    {{ __('Enregistrer') }}
                </button>
            </span>
            <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto">
                <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                {{ __('Annuler') }}
                </button>
            </span>
        </x-slot>

    </x-custom-modal>
</div>
