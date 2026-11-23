<div class ="w-full">
    {{-- Overlay de chargement : affiché pendant le traitement du paiement
         (validation/save puis virement/denied). N'apparaît pas pendant que
         l'utilisateur réfléchit devant la confirmation (aucune requête en cours). --}}
    <div wire:loading.flex wire:target="save, denied"
         class="fixed inset-0 items-center justify-center"
         style="z-index: 1000; background-color: rgba(0, 0, 0, 0.4);">
        <div class="flex items-center gap-3 px-6 py-4 bg-white rounded-lg shadow-xl">
            <svg class="w-6 h-6 text-green-600 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
            </svg>
            <span class="font-semibold text-gray-700">Traitement du paiement en cours…</span>
        </div>
    </div>

    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700 uppercase text-center font-semibold"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:flex flex-row-reverse"
    >
    <x-slot name="title">
        <span class="px-3 align-middle">
            <h1 class="font-semibold"> Depôt vente: {{ $depotvente->purchase->reference }}  / Date d'echeance: {{ date("d-m-Y", strtotime($depotvente->due_date)) }} </h1>
        </span>
    </x-slot>



    <x-slot name="content">
        @if($pushPaymentsDisabled)
            {{-- Interrupteur « paiements Push » coupé depuis le portail développeur --}}
            <div class="p-4 mb-4 font-semibold text-center text-red-800 bg-red-100 border border-red-300 rounded-md">
                {{ \App\Services\Push\PushPaymentSwitch::MESSAGE }}<br>
                Le règlement des dépôts-ventes est indisponible jusqu'à leur rétablissement.
            </div>
        @endif
        @if($step ===1)
            <div class="pl-32 font-semibold col-md-12">


                <p class="my-2">

                    <span class="my-2">Vous êtes sur le point de régler le dépôt vente : <span> <br><br>
                    Producteur : <b class="text-blue-800"> {{ $depotvente->farmer->civility.' '.$depotvente->farmer->lastname.' '.$depotvente->farmer->firstname }}</b><br>
                    Contact : <b class="text-blue-800">{{ $depotvente->farmer->phone }}</b> <br>
                    Montant Total : <b class="text-red-500">{{ format_amount($amountTotal)  }}</b> FCFA
                </p>

                <P>
                    <span class="my-2">Veuillez choisir le mode de paiement : </span>

                </P>

            </div>

        @endif



        @if ($step === 2)

        <div
        x-data="{

            cardAmountRaw: '{{ format_amount($cardAmount ?? $amountTotal ?? 0) }}',
            totalAmount: {{ $amountTotal }},
            cashAmount: 0,
            maxCardAmount: {{ $amountMaxCard ?? 0 }},

             init() {
                // Sauvegarde la valeur initiale au chargement
                this.$wire.set('cardAmount', this.parseNumber(this.cardAmountRaw));

                // Synchronisation lors des changements
                this.$watch('cardAmountRaw', (value) => {
                    const amount = this.parseNumber(value);
                    this.$wire.set('cardAmount', amount);
                    this.cashAmount = this.formatNumber(Math.max(this.totalAmount - amount, 0));
                });
            },

            formatNumber(value) {
                if (value === undefined || value === null || value === '') {
                    return '0';
                } else {
                    return value.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
                }
            },

            parseNumber(value) {
                return parseInt(value.replace(/[\s ]/g, '')) || 0;
            },

            updateCashAmount() {
                let cardAmount = this.parseNumber(this.cardAmountRaw);
                if (cardAmount > this.maxCardAmount) {
                    cardAmount = this.maxCardAmount;
                }
                let cash = this.totalAmount - cardAmount;
                this.cashAmount = this.formatNumber(Math.max(cash, 0));

                // 🔥 Mise à jour de Livewire
                $wire.set('cashAmount', this.parseNumber(this.cashAmount));
                $wire.set('cardAmount', cardAmount);

                // 🔥 Réappliquer le formatage
                this.cardAmountRaw = this.formatNumber(cardAmount);
            }
        }"
    >

        <div class="w-full my-3 gray-400">
            <div class="flex flex-col md:flex-row">
                <div class="w-full px-3 mb-6 md:w-1/2 md:mb-0">
                    <label for="" class="font-semibold">Montant sur carte (FCFA)</label>
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <input
                        wire:model.lazy="cardAmount"
                        x-model="cardAmountRaw"
                         @input.debounce.300ms="cardAmountRaw = formatNumber(parseNumber($event.target.value))"
                        type="text"
                        autocomplete="off"
                        maxlength="11"
                        placeholder="Rentrez le montant à régler sur carte"
                        class="form-control {{ $step == 2 ? 'bg-gray-200' : '' }} border{{ $errors->has('cardAmount') ? ' border-red-500' : '' }} rounded w-full"
                        oninput="this.value = this.value.replace(/[^0-9\s]/g, '');"
                        {{ $step == 2 ? 'disabled' : '' }}
                    >
                    @if($errors->has('cardAmount'))
                        <p class="my-2 text-sm text-red-500">{{ $errors->first('cardAmount') }}</p>
                    @endif
                </div>
            </div>
        </div>

    </div>
        @endif

        @if($step === 3)
            @if($amountMinCard > 0)
                <p class="font-semibold text-center text-red-500">Attention, vous devez régler au moins {{ format_amount($amountMinCard) }} FCFA sur la carte</p>
            @endif
        <div
        x-data="{
            cardAmountRaw: '{{ format_amount($cardAmount ?? $amountTotal ?? 0) }}',
            totalAmount: {{ $amountTotal ?? 0 }},
            cashAmount: 0,
            maxCardAmount: {{ $amountMaxCard }},
            awaitingConfirmation: @entangle('awaitingConfirmation'),

             init() {
                // Sauvegarde la valeur initiale au chargement
                this.$wire.set('cardAmount', this.parseNumber(this.cardAmountRaw));

                // Synchronisation lors des changements
                this.$watch('cardAmountRaw', (value) => {
                    const amount = this.parseNumber(value);
                    this.$wire.set('cardAmount', amount);
                    this.cashAmount = this.formatNumber(Math.max(this.totalAmount - amount, 0));
                });
            },

            formatNumber(value) {
                if (value === undefined || value === null || value === '') {
                    return '0';
                } else {
                    return value.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
                }
            },
            parseNumber(value) {
                return parseInt(value.replace(/[\s ]/g, '')) || 0;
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

                $wire.set('cashAmount', this.parseNumber(this.cashAmount));
                $wire.set('cardAmount', cardAmount);

                window.dispatchEvent(new CustomEvent('depot-vente-card-amount-changed', {
                    detail: { cardAmount }
                }));
            }
        }"
    >
        <div class="w-full my-3 gray-400">
            <div class="flex flex-col md:flex-row">
                <div class="w-full px-3 mb-6 md:w-1/2 md:mb-0">
                    <label for="" class="font-semibold end-6">Montant sur carte (FCFA)</label>
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    {{-- wire:ignore : empêche Livewire de re-morpher (et donc de
                         réinitialiser) le champ à chaque frappe. Alpine garde la
                         main sur l'affichage et la synchro vers Livewire. --}}
                    <input
                        wire:ignore
                        id="depotvente-card-input"
                        x-model="cardAmountRaw"
                        x-on:input="cardAmountRaw = formatNumber(parseNumber($event.target.value)); updateCashAmount()"
                        x-on:blur="cardAmountRaw = formatNumber(parseNumber($event.target.value)); updateCashAmount()"
                        x-bind:disabled="awaitingConfirmation"
                        x-bind:style="awaitingConfirmation ? 'opacity:0.5; cursor:not-allowed;' : ''"
                        type="text"
                        autocomplete="off"
                        maxlength="11"
                        placeholder="Rentrez le montant à régler sur carte"
                        class="form-control border{{ $errors->has('cardAmount') ? ' border-red-500' : '' }} rounded w-full"
                        oninput="this.value = this.value.replace(/[^0-9\s]/g, '');"
                    >
                    @if($errors->has('cardAmount'))
                        <p class="my-2 text-sm text-red-500">{{ $errors->first('cardAmount') }}</p>
                    @endif
                </div>
            </div>
        </div>

        <div class="w-full my-3 gray-400">
            <div class="flex flex-col md:flex-row">
                <div class="w-full px-3 mb-6 md:w-1/2 md:mb-0">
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
                        <p class="my-2 text-sm text-red-500">{{ $errors->first('cashAmount') }}</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
        @endif


     {{-- @if($step === 3)
    <div x-data="{
        cardAmountRaw: '{{ format_amount($cardAmount ?? $amountTotal ?? 0) }}',
        totalAmount: {{ $amountTotal ?? 0 }},
        cashAmount: 0,

        maxCardAmount: {{ $maxCardAmount ?? 0 }},
        minCardAmount: {{ $amountTotal * 0.2 }},

        init() {
            this.updateCashAmount();
        },

        formatNumber(value) {
            if (!value) return '0';
            return value.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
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
                        $wire.set('cardAmount', cardAmount); // Update Livewire property
                    }
        }"
        >
            <div class="w-full my-3 gray-400">
                <p class="m-4 font-semibold text-red-500">
                    Attention, vous devez régler au moins {{ format_amount($amountTotal*0.5) }} FCFA sur la carte
                </p>

                <!-- Input Carte -->
                <div class="flex flex-col md:flex-row">
                    <div class="w-full px-3 mb-6 md:w-1/2 md:mb-0">
                        <label class="font-semibold">Montant sur carte (FCFA)</label>
                    </div>
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <input
                            x-model="cardAmountRaw"
                            x-on:input="cardAmountRaw = formatNumber(parseNumber($event.target.value)); updateCashAmount()"
                            type="text"
                            class="form-control border{{ $errors->has('cardAmount') ? ' border-red-500' : '' }} rounded w-full"
                            oninput="this.value = this.value.replace(/[^0-9\s]/g, '')"
                        >
                        @if($errors->has('cardAmount'))
                            <p class="text-sm text-red-500">{{ $errors->first('cardAmount') }}</p>
                        @endif
                    </div>
                </div>

                <!-- Input Espèces -->
                <div class="flex flex-col md:flex-row">
                    <div class="w-full px-3 mb-6 md:w-1/2 md:mb-0">
                        <label class="font-semibold">Montant en espèce (FCFA)</label>
                    </div>
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <input
                            x-bind:value="cashAmount"
                            type="text"
                            class="w-full bg-gray-200 border rounded form-control"
                            disabled
                        >
                    </div>
                </div>
            </div>
        </div>
     @endif
     --}}






     @if($step === 4)
     <?php
        $cashAmount = $amountTotal;

        $cardAmount = 0;
     ?>
     <div
     x-data="{
         cashAmountRaw: '{{ format_amount($cashAmount) }}',
         formatNumber(value) {
             if (!value) return '0';
             return value.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
         },

         parseNumber(value) {
             return parseInt(value.replace(/\s/g, '')) || 0;
         },

         updateCashAmount(value) {
                this.cashAmountRaw = this.formatNumber(value);
                $wire.set('cashAmount', this.parseNumber(value)); // 🔥 Mise à jour Livewire
            }


     }"
     x-init="updateCashAmount('{{ format_amount($cashAmount ?? 0) }}')"
     >

     <div class="w-full my-3 gray-400">
         <div class="flex flex-col md:flex-row">
             <div class="w-full px-3 mb-6 md:w-1/2 md:mb-0">
                 <label for="" class="font-semibold">Montant en espèce (FCFA) : {{ format_amount($cashAmount) }}</label>
             </div>
             <div class="w-full px-3 mb-6 md:w-1/2 md:mb-0">
                 <input
                     type="text"
                     maxlength="11"

                     x-model="cashAmountRaw"

                     readonly
                     placeholder="Rentrez le montant en carte"
                     class="form-control bg-gray-200 border{{ $errors->has('cashAmount') ? ' border-red-500' : '' }} rounded w-full"
                 >
                 @if($errors->has('cashAmount'))
                     <p class="my-2 text-sm text-red-500">{{ $errors->first('cashAmount') }}</p>
                 @endif
             </div>
         </div>
     </div>
    </div>


     @endif


    </x-slot>
    <x-slot name="buttons">
        <div class="flex justify-center w-full gap-4 mt-4">
            @if($step > 1)
                <span class="flex rounded-md shadow-sm sm:w-auto">
                    <button class="px-6 py-2 bg-green-500 btn-primary" wire:click="prevStep" type="button"
                        {{ $awaitingConfirmation ? 'disabled' : '' }}
                        style="{{ $awaitingConfirmation ? 'opacity:0.5; cursor:not-allowed;' : '' }}">
                        <span>Retour</span>
                    </button>
                </span>
            @endif

            @if($pushPaymentsDisabled)
                {{-- Aucun bouton de paiement : save() et denied() refusent de toute façon. --}}
            @elseif($step < 2)
                <span class="flex rounded-md shadow-sm sm:w-auto">
                    <button class="px-6 py-2 bg-green-500 btn-primary" wire:click="paiementTotal" type="button">
                        <span>Paiement Total</span>
                    </button>
                </span>

                <span class="flex rounded-md shadow-sm sm:w-auto">
                    <button class="inline-block px-6 py-2 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none btn-green hover:bg-gray-100 focus:shadow-outline"
                        wire:click="paiementMixte" type="button">
                        <span>Paiement Mixte</span>
                    </button>
                </span>
            @else
                <span class="flex rounded-md shadow-sm sm:w-auto">
                    <button
                        x-data="{
                            cardBelowMin: {{ $cardBelowMin ? 'true' : 'false' }},
                            soldeInsuffisant: {{ $soldeInsuffisant ? 'true' : 'false' }},
                            awaitingConfirmation: @entangle('awaitingConfirmation'),
                            get isDisabled() { return this.cardBelowMin || this.soldeInsuffisant || this.awaitingConfirmation; },
                            async submit() {
                                // Commit la valeur RÉELLE du champ carte avant de valider,
                                // pour que la validation serveur ne s'appuie jamais sur un
                                // cardAmount périmé (course de synchro après effacer/ressaisir).
                                const el = document.getElementById('depotvente-card-input');
                                if (el) {
                                    const max = {{ (int) $amountMaxCard }};
                                    let card = parseInt(String(el.value).replace(/[^0-9]/g, '')) || 0;
                                    if (card > max) card = max;
                                    await $wire.set('cardAmount', card);
                                }
                                $wire.call('save');
                            }
                        }"
                        x-on:depot-vente-card-amount-changed.window="cardBelowMin = $event.detail.cardAmount < {{ (int) $amountMinCard }}"
                        x-bind:class="isDisabled ? 'bg-customPrimary-disabled px-6 py-2 rounded-md text-white' : 'btn-primary'"
                        x-bind:disabled="isDisabled"
                        x-on:click="submit()" type="button">
                        <span>{{ __('Valider') }}</span>
                    </button>
                </span>
            @endif
        </div>
    </x-slot>


    </x-custom-modal>
</div>
