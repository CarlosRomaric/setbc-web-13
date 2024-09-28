<div class ="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700 uppercase text-center font-semibold"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:flex flex-row-reverse"
    >
    <x-slot name="title">
        <span class="px-3 align-middle">
            <h1 class="font-semibold"> Depôt vente: {{ $depotvente->purchase->reference }}  / Date d'echeance: {{ date("d-m-Y", strtotime($depotvente->due_date)) }}</h1>
        </span>
    </x-slot>

    <x-slot name="content">
        @if($step ===1)
            <div class="col-md-12">
                   
                <span class="text-center">
                   <h2 class="font-semibold">
                   
                        Vous êtes sur le point de régler le producteur <b class="text-blue-800"><br> {{ $depotvente->farmer->civility.' '.$depotvente->farmer->lastname.' '.$depotvente->farmer->firstname }}</b><br> 
                        Montant: <b class="text-red-500">{{ format_amount($amountTotal)  }}</b> FCFA
                   </h2>
                    
                </span>
            </div>
            
        @else
           
                  <div class="">
                    <div class="w-full px-3 bg-amber-300 my-6  text-center">
                        <h2 class="font-semibold">
                           
                            Le solde de votre coopérative est de : 
                            <b class="text-red-800">{{ format_amount($soldeAgribusiness) }} FCA</b>
                        </h2>
                        <h2 class="font-semibold">
                        
                            Le montant à régler est de : 
                            <b class="text-red-800">{{ format_amount($amountTotal)  }} FCA</b>
                        </h2>
                        
                    </div>
                  </div>

                    <div 
                        x-data="{ 
                            cardAmountRaw: '{{ $amountTotal ?? 0 }}',
                            totalAmount: {{ $amountTotal ?? 0 }}, 
                            cashAmount: 0, 
                            maxCardAmount: 2000000,
                            formatNumber(value) {
                                if (value === undefined || value === null || value === '') {
                                    return '0';
                                } else {
                                    return value.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
                                }
                            },
                            parseNumber(value) {
                                return parseInt(value.replace(/\s/g, '')) || 0;
                            },
                            calculateCashAmount() {
                                let cardAmount = this.parseNumber(this.cardAmountRaw);
                                let result;
                                if (this.totalAmount > this.maxCardAmount) {
                                    cardAmount = this.maxCardAmount;
                                    result = this.totalAmount - this.maxCardAmount;
                                } else {
                                    cardAmount = this.totalAmount;
                                    result = 0;
                                }
                                this.cashAmount = result;
                                this.cardAmountRaw = this.formatNumber(cardAmount);
                                return this.formatNumber(result);
                            },
                            updateCashAmount() {
                                let cardAmount = this.parseNumber(this.cardAmountRaw);
                                if (cardAmount > this.maxCardAmount) {
                                    cardAmount = this.maxCardAmount;
                                }
                                this.cashAmount = this.totalAmount - cardAmount;
                                this.cashAmount = Math.max(this.cashAmount, 0);
                                this.cashAmount = this.formatNumber(this.cashAmount);
                                
                                // Inform Livewire about the updated cashAmount
                                $wire.set('cashAmount', this.parseNumber(this.cashAmount));
                            }
                        }" 
                        x-init="
                            cardAmountRaw = formatNumber(parseNumber(cardAmountRaw));
                            cashAmount = calculateCashAmount();
                        "
                    >
                        <div class="w-full gray-400 my-3">
                            <div class="flex flex-col md:flex-row">
                                <div class="w-full md:w-1/2 px-3 mb-6 md:mb-0">
                                    <label for="" class="font-semibold end-6">Montant sur carte (FCFA)</label>
                                </div>
                                <div class="w-full px-3 mb-6 md:mb-0">
                                    <input
                                        wire:model.lazy="cardAmount" 
                                        x-model="cardAmountRaw"
                                        x-on:input="cardAmountRaw = formatNumber(parseNumber($event.target.value)); updateCashAmount()"
                                        type="text"
                                        autocomplete="off"
                                        maxlength="11"
                                        placeholder="Rentrez le montant à régler sur carte" 
                                        class="form-control border{{ $errors->has('cardAmount') ? ' border-red-500' : '' }} rounded w-full"
                                        oninput="this.value = this.value.replace(/[^0-9\s]/g, '');"
                                        {{ ( $soldeAgribusiness >= $amountTotal ) ? 'readonly' : '' }}
                                    >
                                    @if($errors->has('cardAmount'))
                                        <p class="text-red-500 text-sm">{{ $errors->first('cardAmount') }}</p>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="w-full gray-400 my-3">
                            <div class="flex flex-col md:flex-row">
                                <div class="w-full md:w-1/2 px-3 mb-6 md:mb-0">
                                    <label for="" class="font-semibold end-6">Montant en espèce (FCFA)</label>
                                </div>
                                <div class="w-full px-3 mb-6 md:mb-0">
                                    <input
                                        type="text"
                                        maxlength="11"
                                        x-bind:value="cashAmount"
                                        wire:model="cashAmount"
                                        placeholder="Rentrez le montant en espèce" 
                                        class="form-control bg-gray-200 border{{ $errors->has('cashAmount') ? ' border-red-500' : '' }} rounded w-full"
                                        oninput="this.value = this.value.replace(/[^0-9\s]/g, '');"
                                        disabled
                                    >
                                    @if($errors->has('cashAmount'))
                                        <p class="text-red-500 text-sm">{{ $errors->first('cashAmount') }}</p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                 

             
                             
        @endif
    </x-slot>
    <x-slot name="buttons">
       <div class="flex justify-between mt-4">
            @if($step > 1)
                <span class="flex w-full mx-5 rounded-md shadow-sm sm:ml-3 sm:w-auto">
                    <button class="btn-primary bg-green-500"  wire:click="prevStep"    type="button" >
                        <span  > Pécédent</span>
                    
                    </button>
                </span>
            @endif

            @if($step < 2)
                <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                    <button class="btn-primary bg-green-500"  wire:click="nextStep"   type="button">
                        <span  > Suivant</span>
                    </button>
                </span>
            @else
                
                <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto">
                    <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                    {{ __('Annuler') }}
                    </button>
                </span>
                <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                {{--    <button class="btn-primary bg-green-500"  wire:loading.attr="disabled" wire:click="save"   type="button">
                        <span wire:loading wire:target="save" class="custom-loader"> Chargement en cours ...</span>
                        <span wire:loading.remove>{{ __('Valider') }}</span>
                    </button>  --}}
                    <button class="{{ ( $soldeAgribusiness <= 0 ) ? 'bg-customPrimary-disabled px-3 rounded-md text-white' : 'btn-primary' }}"  wire:click="save"  type="button" {{ ( $soldeAgribusiness <= 0 ) ? 'disabled' : '' }}>
                        <span >{{ __('Valider') }}</span>
                    </button>
                    
                </span>
            @endif
            
       </div>
       
    </x-slot>

    </x-custom-modal>
</div>







