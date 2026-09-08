{{--
    Fenêtre « État du paiement ».

    Le verdict vient de Purchase::etatVersement() ; cette vue ne fait que
    l'habiller. Le ton vaut ok | attente | alerte | echec | neutre, et un seul
    est vert — même parti pris que le badge de Nova : tout ce qui n'est pas
    confirmé doit rester visuellement « en cours » ou « en échec », jamais
    rassurant.
--}}
<div class="p-6">

    @if (! $purchase)

        <h1 class="text-lg font-bold text-gray-800">État du paiement</h1>
        <p class="mt-3 text-sm text-gray-600">
            Cet achat est introuvable. Il a pu être supprimé depuis l'ouverture de la page.
        </p>

    @else

        @php
            // Chaque ton porte sa couleur de fond, de texte, de bordure et sa
            // pastille. Une seule table : la fenêtre et le reste de
            // l'application parlent ainsi le même langage visuel.
            $tons = [
                'ok'      => ['fond' => 'bg-green-50',  'bordure' => 'border-green-400',  'texte' => 'text-green-800',  'pastille' => 'bg-green-500'],
                'attente' => ['fond' => 'bg-yellow-50', 'bordure' => 'border-yellow-400', 'texte' => 'text-yellow-800', 'pastille' => 'bg-yellow-500'],
                'alerte'  => ['fond' => 'bg-orange-50', 'bordure' => 'border-orange-400', 'texte' => 'text-orange-800', 'pastille' => 'bg-orange-500'],
                'echec'   => ['fond' => 'bg-red-50',    'bordure' => 'border-red-400',    'texte' => 'text-red-800',    'pastille' => 'bg-red-500'],
                'neutre'  => ['fond' => 'bg-gray-50',   'bordure' => 'border-gray-400',   'texte' => 'text-gray-700',   'pastille' => 'bg-gray-400'],
            ];

            $ton = $tons[$etat['ton']] ?? $tons['neutre'];
        @endphp

        <div class="flex items-start justify-between">
            <div>
                <h1 class="text-lg font-bold text-gray-800">État du paiement</h1>
                <p class="mt-1 text-xs text-gray-500">
                    Achat {{ $purchase->reference }}
                    · {{ $purchase->isMobileMoney() ? 'Mobile Money' : 'Carte / espèces' }}
                </p>
            </div>

            <button type="button"
                    wire:click="$emit('closeModal')"
                    class="text-2xl leading-none text-gray-400 hover:text-gray-600"
                    aria-label="Fermer">
                &times;
            </button>
        </div>

        {{-- Le verdict, en tête : c'est ce qu'on vient chercher. --}}
        <div class="flex items-start p-4 mt-5 border-l-4 rounded {{ $ton['fond'] }} {{ $ton['bordure'] }}">
            <span class="inline-block w-3 h-3 mt-1 mr-3 rounded-full flex-none {{ $ton['pastille'] }}"></span>
            <div>
                <div class="text-base font-bold {{ $ton['texte'] }}">
                    {{ $etat['libelle'] }}
                </div>
                <p class="mt-2 text-sm leading-relaxed text-gray-700">
                    {{ $etat['detail'] }}
                </p>
            </div>
        </div>

        {{--
            Les repères qui permettent de vérifier chez Push. Le producteur et le
            montant situent l'opération ; le numéro Mobile Money n'apparaît que
            pour ce canal, où il est la destination réelle des fonds.
        --}}
        <dl class="mt-5 text-sm">
            <div class="flex justify-between px-3 py-2 bg-gray-100 rounded-t">
                <dt class="text-gray-600">Producteur</dt>
                <dd class="font-semibold text-gray-800">
                    {{ optional($purchase->farmer)->lastname }} {{ optional($purchase->farmer)->firstname }}
                </dd>
            </div>

            <div class="flex justify-between px-3 py-2">
                <dt class="text-gray-600">Montant de l'achat</dt>
                <dd class="font-semibold text-gray-800">
                    {{ format_amount($purchase->purchaseItems->sum('amount')) }} FCFA
                </dd>
            </div>

            @if ($purchase->isMobileMoney())
                <div class="flex justify-between px-3 py-2 bg-gray-100">
                    <dt class="text-gray-600">Numéro Mobile Money</dt>
                    <dd class="font-semibold text-gray-800">
                        {{ $purchase->mobile_money_phone ? format_phone($purchase->mobile_money_phone) : '—' }}
                    </dd>
                </div>
            @endif

            <div class="flex justify-between px-3 py-2 {{ $purchase->isMobileMoney() ? '' : 'bg-gray-100' }} rounded-b">
                <dt class="text-gray-600">Date de l'achat</dt>
                <dd class="font-semibold text-gray-800">
                    {{ date('d-m-Y à H:i', strtotime($purchase->created_at)) }}
                </dd>
            </div>
        </dl>

        <div class="mt-6 text-right">
            <button type="button"
                    wire:click="$emit('closeModal')"
                    class="px-4 py-2 text-white rounded btn bg-customPrimary-light">
                Fermer
            </button>
        </div>

    @endif

</div>
