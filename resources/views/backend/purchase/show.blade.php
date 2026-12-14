@extends('backend.layouts.app')
@section('section-title')
    <a href="{{ route('backend.purchases.index') }}" class="uppercase text-customPrimary-normal hover:text-customPrimary-light">Historique des achats /</a>
   <b class="uppercase"> Details</b>
@endsection
@push('styles')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.3.1/dist/leaflet.css"
          integrity="sha512-Rksm5RenBEKSKFjgI3a41vrjkw4EVPlJ3+OiI65vTjIdo9brlAacEuKOiQ5OFh7cOI1bkDwLqdLw3Zg0cRJAAQ=="
          crossorigin=""/>
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.4.1/dist/MarkerCluster.css" />
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.4.1/dist/MarkerCluster.Default.css" />

    <style>
        #mapid { min-height: 500px; }
    </style>
@endpush
@section('content')
    <div class="flex justify-center my-4 overflow-hidden bg-white rounded shadow max-w-7xl">
        <div class="w-full p-10">
            <div class="flex flex-row">
                <div class="flex w-4/12 gray-400">
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <h1 class="text-xl font-bold">Informations du producteur</h1>
                        <hr>
                        <div class="py-2">
                            @if ($purchase->farmer && $purchase->farmer->picture)
                                <img class="w-24 h-30" src='{{ asset("storage/{$purchase->farmer->picture}") }}' alt="Photo du producteur">
                            @endif
                            <div class="flex flex-col p-2 mt-2 bg-white">
                                @if ($purchase->farmer && $purchase->farmer->agribusiness_id)
                                    <div class="font-bold text-md">COOPERATIVE</div>
                                    <div class="text-md">{{ $purchase->farmer->agribusiness ? $purchase->farmer->agribusiness->sigle : "" }}</div>
                                @endif
                                @if ($purchase->farmer && $purchase->farmer->buyer_id)
                                    <div class="font-bold text-md">ACHETEUR</div>
                                    <div class="text-md">{{ $purchase->farmer && $purchase->farmer->buyer ? ($purchase->farmer->buyer->name ?: "{$purchase->farmer->buyer->lastname} {$purchase->farmer->buyer->firstname}") : "" }}</div>
                                @endif
                            </div>
                            <div class="flex flex-col p-2 mt-2 bg-gray-100">
                                <h1 class="font-bold text-md">Matricule</h1>
                                <h1 class="text-md">{{ $purchase->farmer ? $purchase->farmer->identifier : "" }}</h1>
                            </div>
                            <div class="flex flex-col p-2 mt-2 bg-white">
                                <h1 class="font-bold text-md">Nom et prénoms</h1>
                                <h1 class="text-md">{{ $purchase->farmer ? "{$purchase->farmer->civility} {$purchase->farmer->lastname} {$purchase->farmer->firstname}" : "" }}</h1>
                            </div>
                            <div class="flex flex-col p-2 mt-2 bg-gray-100">
                                <h1 class="font-bold text-md">Contact</h1>
                                <h1 class="text-md">{{ $purchase->farmer ? $purchase->farmer->phone : "" }}</h1>
                            </div>
                            <div class="flex flex-col p-2 mt-2 bg-white">
                                <h1 class="font-bold text-md">Date de naissance</h1>
                                {{--
                                    Le lieu de naissance a ete retire en meme temps que le libelle :
                                    le garder sous un intitule qui annonce la seule date ferait lire
                                    « ne le 12-08-1980 a Daloa » comme une date, lieu compris.

                                    Le test « birthday » n'est pas cosmetique : strtotime('') vaut 0,
                                    donc date() y repondrait « 01-01-1970 ». Une date de naissance
                                    absente doit rester VIDE — une case vide fait poser une question,
                                    une date fausse se lit et fait decider.
                                --}}
                                <h1 class="text-md">{{ $purchase->farmer && $purchase->farmer->birthday ? date('d-m-Y', strtotime($purchase->farmer->birthday)) : "" }}</h1>
                            </div>
                            <div class="flex flex-col p-2 mt-2 bg-gray-100">
                                <h1 class="font-bold text-md">Résidence / Délégation</h1>
                                <h1 class="text-md">{{ $purchase->farmer ? "{$purchase->farmer->residence} / {$purchase->farmer->delegation}" : "" }}</h1>
                            </div>
                            <div class="flex flex-col p-2 mt-2 bg-white">
                                <h1 class="font-bold text-md">Type d'achat</h1>
                                <h1 class="text-md">
                                    @if($purchase->origin=="ONLINE")
                                        EN LIGNE
                                    @else
                                        HORS LIGNE
                                    @endif
                                </h1>
                                @switch($purchase->status)
                                    @case('PAYE')
                                            <div class="font-bold text-green-600 uppercase">
                                                PAIEMENT EFFECTUÉ
                                            </div>
                                        @if(!empty($purchase->depotventes->toArray()))
                                            <div class="font-bold text-yellow-600 uppercase">
                                                DEPOT VENTE
                                            </div>
                                        @else
                                            <div class="font-bold text-blue-600 uppercase">
                                                VENTE DIRECTE
                                            </div>
                                        @endif
                                    @break

                                    @case('IMPAYE')

                                        @if(!empty($purchase->depotventes->toArray()))
                                            <div class="font-bold text-red-600 uppercase">
                                                PAIEMENT NON EFFECTUÉ
                                            </div>
                                            <div class="font-bold text-yellow-600 uppercase">
                                                DEPOT VENTE
                                            </div>
                                        @endif
                                        @if($purchase->paiementEnVerification())
                                            {{-- Push n'a pas repondu : ni paye ni echoue, relance bloquee. Orange, pas rouge. --}}
                                            <div class="font-bold text-amber-600 uppercase" title="Push n'a pas encore confirme le depot : relance bloquee, mise a jour automatique.">
                                                PAIEMENT EN VERIFICATION PUSH
                                            </div>
                                            <div class="font-bold text-blue-600 uppercase">
                                                VENTE DIRECTE
                                            </div>
                                        @elseif(!empty($purchase->paiementFaileds->toArray()))
                                            <div class="font-bold text-red-600 uppercase">
                                                PAIEMENT EN ATTENTE
                                            </div>
                                            <div class="font-bold text-blue-600 uppercase">
                                                VENTE DIRECTE
                                            </div>
                                        @else
                                            <div class="font-bold text-red-600 uppercase">
                                                PAIEMENT EN ATTENTE
                                            </div>
                                            <div class="font-bold text-blue-600 uppercase">
                                                VENTE DIRECTE
                                            </div>
                                        @endif
                                    @break

                                    @case(NULL)
                                        <div class="font-bold text-red-600 uppercase">
                                            PAIEMENT NON EFFECTUÉ
                                        </div>

                                        <div class="font-bold text-yellow-600 uppercase">
                                            DEPOT VENTE
                                        </div>

                                    @break

                                    @default

                                @endswitch
                                {{--
                                    @if($purchase->status == 'PAYE')

                                        @if(!empty($purchase->depotventes->toArray()))
                                        <div class="font-bold text-green-600 uppercase">
                                            Vente Directe
                                        </div>
                                        @endif
                                        <div class="font-bold text-green-600 uppercase">
                                            PAIEMENT EFFECTUÉ
                                        </div>
                                    @elseif(!empty($purchase->depotventes->toArray()))

                                        <div class="font-bold text-red-600 uppercase">
                                            DEPOT VENTE
                                        </div>

                                    @else
                                        <div class="font-bold text-red-600 uppercase">
                                            PAIEMENT EN ATTENTE
                                        </div>
                                    @endif
                                --}}
                            </div>
                            <div class="flex flex-col p-2 mt-2 bg-gray-100">
                                <h1 class="font-bold text-md">Produit</h1>
                                <h1 class="text-md">{{ $purchase->year->speculation->speculation_name }}</h1>
                            </div>
                            <div class="flex flex-col p-2 mt-2">
                                <h1 class="font-bold text-md">Certification</h1>
                                <h1 class="text-md">{{ $purchase->certifications }}</h1>
                            </div>
                            @if(Gate::check('BOUTTON RECLAMATION ACHAT'))
                            <div class="flex flex-col p-2 mt-2 text-center">
                                <a onclick="Livewire.emit('openModal', 'reclamation.reclamation-component', { purchaseId: '{{ $purchase->id }}' })" class="py-2 text-white rounded cursor-pointer btn bg-customPrimary-light">
                                    Réclamation

                                </a>
                            </div>
                            @endif

                            {{--
                                « L'argent est-il arrive chez le producteur ? »

                                Cet etat vivait dans une colonne de l'historique des
                                achats. L'y calculer imposait de rapprocher l'operation
                                Push de CHAQUE ligne affichee ; ouvert pour un seul
                                achat, le rapprochement redevient une simple relation.

                                Aucune permission ne le garde : il ne montre rien que
                                le detail de la transaction n'affiche deja, il le
                                traduit seulement en « recu / pas recu / a relancer ».
                            --}}
                            <div class="flex flex-col p-2 mt-2 text-center">
                                <a onclick="Livewire.emit('openModal', 'purchase.etat-versement-modal', { purchaseId: '{{ $purchase->id }}' })"
                                   class="py-2 text-gray-800 bg-gray-200 rounded cursor-pointer btn hover:bg-gray-300">
                                    État du paiement
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="flex flex-col w-8/12 gray-400">
                    <h1 class="text-xl font-bold">Details de la transaction</h1>
                    <hr>
                    <div class="w-full py-2">
                        @php
                            // Alternance stricte des fonds de ligne : gris, blanc, gris, blanc…
                            //
                            // Les classes étaient écrites en dur sur chaque <tr>, ce qui ne pouvait
                            // pas tenir : la ligne « Numéro mobile money » ci-dessous n'apparaît que
                            // pour un achat Mobile Money, et son absence décalait toute la suite —
                            // on obtenait deux fonds gris consécutifs sur un achat direct.
                            //
                            // Le compteur, lui, n'avance que sur les lignes RÉELLEMENT rendues :
                            // l'alternance reste donc juste dans les deux cas.
                            $rowIndex = 0;
                            $rowClass = function () use (&$rowIndex) {
                                $background = $rowIndex++ % 2 === 0 ? 'bg-gray-100' : 'bg-white';

                                return $background . ' hover:bg-gray-200 focus-within:bg-gray-200';
                            };
                        @endphp
                        <table class="w-full whitespace-nowrap">
                            <tr class="{{ $rowClass() }}">
                                <td class="w-full px-6 py-4 border-t">
                                    <div class="font-bold text-md">Date de la transaction</div>
                                </td>
                                <td class="w-full px-6 py-4 border-t">
                                    {{ date('d-m-Y H:i:s', strtotime($purchase->created_at)) }}
                                </td>
                            </tr>
                            <tr class="{{ $rowClass() }}">
                                <td class="w-full px-6 py-4 border-t">
                                    <div class="font-bold text-md">Référence de la transaction</div>
                                </td>
                                <td class="w-full px-6 py-4 border-t">
                                    {{ $purchase->reference }}
                                </td>
                            </tr>
                            <tr class="{{ $rowClass() }}">
                                <td class="w-full px-6 py-4 border-t">
                                    <div class="font-bold text-md">Quantité totale (Kg)</div>
                                </td>
                                <td class="w-full px-6 py-4 border-t">
                                    {{ $purchase->purchaseItems->reduce(function ($total, $item) {return $total + $item->weight;}, 0) }}
                                </td>
                            </tr>
                            {{-- La ligne n'apparaît que pour un achat Mobile Money : on y montre le
                                 logo de l'opérateur et le numéro destinataire. Un achat classique
                                 n'affiche aucune ligne « mode de paiement ». --}}
                            @if($purchase->isMobileMoney())
                                @php
                                    // Logo de l'opérateur d'après le préfixe du numéro (07 Orange, 05 MTN, 01 Moov).
                                    $mmLogos = [
                                        \App\Models\Purchase::MM_OPERATOR_ORANGE => 'orange.jpeg',
                                        \App\Models\Purchase::MM_OPERATOR_MTN    => 'mtn.jpeg',
                                        \App\Models\Purchase::MM_OPERATOR_MOOV   => 'moov.jpeg',
                                    ];
                                    $mmOperator = $purchase->mobileMoneyOperator();
                                    $mmLogo = $mmOperator ? ($mmLogos[$mmOperator] ?? null) : null;
                                @endphp
                                <tr class="{{ $rowClass() }}">
                                    <td class="w-full px-6 py-4 border-t">
                                        <div class="font-bold text-md">Numéro mobile money</div>
                                    </td>
                                    <td class="w-full px-6 py-4 border-t">
                                        @if($mmLogo)
                                            <img src="{{ asset('assets/images/'.$mmLogo) }}" alt="{{ $mmOperator }}" title="Mobile Money — {{ $mmOperator }}" style="height:28px; display:inline-block; vertical-align:middle;">
                                        @else
                                            <span class="inline-block px-2 py-1 text-xs font-bold text-white uppercase bg-purple-600 rounded">Mobile Money</span>
                                        @endif
                                        @if(!empty($purchase->mobile_money_phone))
                                            <span class="ml-2 text-gray-700">{{ $purchase->mobile_money_phone }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endif
                            <tr class="{{ $rowClass() }}">
                                <td class="w-full px-6 py-4 border-t">
                                    <div class="font-bold text-md">
                                        {{ $purchase->isMobileMoney() ? 'Montant sur compte Mobile Money (FCFA)' : 'Montant réglé via PUSH (FCFA)' }}
                                    </div>
                                </td>
                                <td class="w-full px-6 py-4 border-t">
                                    {{ format_amount($purchase->isMobileMoney() ? $purchase->deposit_amount : $purchase->amount_push) }}
                                </td>
                            </tr>
                            <tr class="{{ $rowClass() }}">
                            <td class="w-full px-6 py-4 border-t">
                                    <div class="font-bold text-md">Montant Espèce (FCFA)</div>
                                </td>
                                <td class="w-full px-6 py-4 border-t">
                                {{-- La part espèces vient de cash_amount, transmise par le mobile
                                     pour les deux parcours. Elle valait autrefois le TOTAL de l'achat
                                     sur un règlement Mobile Money, faute d'être calculée à part. --}}
                                @if($purchase->isMobileMoney())
                                    {{ format_amount($purchase->cash_amount) }}
                                @elseif($purchase->depotVentes->first())
                                    {{ format_amount($purchase->cash_amount) }}
                                @else
                                    {{ ($totalAmount = $purchase->purchaseItems->reduce(function ($total, $item) { return $total + $item->amount; }, 0) - $purchase->amount_push) < 0 ? "Les données seront mises à jour une fois la synchronisation du terminal effectuée." : format_amount($totalAmount) }}
                                @endif

                                </td>
                            </tr>
                            <tr class="{{ $rowClass() }}">

                                <td class="w-full px-6 py-4 border-t">
                                    <div class="font-bold text-md">Montant total (FCFA)</div>
                                </td>
                                <td class="w-full px-6 py-4 border-t">
                                    {{-- Le montant total transmis par le mobile fait foi quand il est là ;
                                         sinon on retombe sur la somme des sacs, comme avant.
                                         Voir Purchase::displayTotalAmount(). --}}
                                    {{ format_amount($purchase->displayTotalAmount()) }}
                                </td>
                            </tr>
                            <tr class="{{ $rowClass() }}">
                                <td class="w-full px-6 py-4 border-t">
                                    <div class="font-bold text-md">Opération effectuée par</div>
                                </td>
                                <td class="w-full px-6 py-4 border-t">
                                    {{ $purchase->user ? "{$purchase->user->lastname} {$purchase->user->firstname}" : "" }}
                                </td>
                            </tr>
                        </table>
                        <div class="flex flex-col p-2 mt-5">
                            <h1 class="font-bold text-md">Détails de la pesée des sacs</h1>
                            <hr>
                        </div>
                        <div class="flex flex-col p-2 mt-2 bg-white">
                            @if($purchase->purchaseItems->count() > 0)
                                <table class="w-full whitespace-nowrap">
                                    <thead>
                                    <tr class="font-bold text-left">
                                        <th class="px-6 pt-5 pb-4">Scellé(s)</th>
                                        <th class="px-6 pt-5 pb-4">Poids (Kg)</th>
                                        <th class="px-6 pt-5 pb-4">Montant (FCFA)</th>
                                        <!-- <th class="px-6 pt-5 pb-4">Statut</th> -->
                                    </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($purchase->purchaseItems as $item)
                                            <tr class="hover:bg-gray-100 focus-within:bg-gray-100">
                                                @if(isset($code) && $item->code==$code)
                                                    <td class="w-full px-6 py-4 text-gray-100 text-red-500 border-t">{{ $item->code }}</td>
                                                    <td class="w-full px-6 py-4 text-gray-100 text-red-500 border-t">{{ number_format($item->weight,2) }}</td>
                                                    <td class="w-full px-6 py-4 text-gray-100 text-red-500 border-t">{{ format_amount($item->amount) }}</td>
                                                @else
                                                    <td class="w-full px-6 py-4 border-t ">{{ $item->code }}</td>
                                                    <td class="w-full px-6 py-4 border-t">{{ number_format($item->weight,2) }}</td>
                                                    <td class="w-full px-6 py-4 border-t">{{ format_amount($item->amount) }}</td>
                                                @endif

                                                <!-- <td class="w-full px-6 py-4 border-t">{{ count($item->verifiedPurchaseItem()->get())==1 ? 'RECEPTIONNÉ' : 'NON RECEPTIONNÉ' }}</td> -->
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @else
                                Les données seront mises à jour une fois la synchronisation du terminal effectuée.
                            @endif
                        </div>
                    </div>
                    <label>Lieu de la transaction</label>
                    <div id="mapid" class="z-30" style="z-index:1;"></div>
                </div>
            </div>
        </div>
    </div>
@endsection
@push('scripts')
    <!-- Make sure you put this AFTER Leaflet's CSS -->
    <script src="https://unpkg.com/leaflet@1.3.1/dist/leaflet.js"
            integrity="sha512-/Nsx9X4HebavoBvEBuyp3I7od5tA0UzAxs+j83KgC8PU0kgB4XiK4Lfe4y4cgBtaRJQEIFCW+oC506aPT2L1zw=="
            crossorigin=""></script>
    <script src="https://unpkg.com/leaflet.markercluster@1.4.1/dist/leaflet.markercluster.js"></script>

    <script>
        @if ($purchase->latitude && $purchase->longitude)
        var map = L.map('mapid').setView([{{ $purchase->latitude }}, {{ $purchase->longitude }}], {{ config('leaflet.zoom_level') }});
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        }).addTo(map);
        var markers = L.markerClusterGroup();
        var marker = L.marker([{{ $purchase->latitude }}, {{ $purchase->longitude }}])
            .bindPopup(function (layer) {
                return layer.feature.properties.map_popup_content;
            });
        markers.addLayer(marker);
        map.addLayer(markers);
        var theMarker;
        map.on('click', function(e) {
            let latitude = '{{ $purchase->latitude }}';
            let longitude = '{{ $purchase->longitude }}';

            if (theMarker != undefined) {
                map.removeLayer(theMarker);
            }

            var popupContent = "Les coordonnées de l'endroit d'achat sont : " + latitude + ", " + longitude + ".";
            theMarker = L.marker([latitude, longitude]).addTo(map);
            theMarker.bindPopup(popupContent)
                .openPopup();
        });
        @endif
    </script>
@endpush
