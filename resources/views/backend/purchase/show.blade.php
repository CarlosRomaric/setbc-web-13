@extends('backend.layouts.app')
@section('section-title')
    <a href="{{ route('backend.purchases.index') }}" class="text-customPrimary-normal hover:text-customPrimary-light uppercase">Historique des achats /</a>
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
    <div class="bg-white rounded shadow overflow-hidden max-w-7xl my-4 flex justify-center">
        <div class="w-full p-10">
            <div class="flex flex-row">
                <div class="w-4/12 flex gray-400">
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <h1 class="text-xl font-bold">Informations du producteur</h1>
                        <hr>
                        <div class="py-2">
                            @if ($purchase->farmer && $purchase->farmer->picture)
                                <img class="w-24 h-30" src='{{ asset("storage/{$purchase->farmer->picture}") }}' alt="Photo du producteur">
                            @endif
                            <div class="flex flex-col bg-white p-2 mt-2">
                                @if ($purchase->farmer && $purchase->farmer->agribusiness_id)
                                    <div class="text-md font-bold">COOPERATIVE</div>
                                    <div class="text-md">{{ $purchase->farmer->agribusiness ? $purchase->farmer->agribusiness->sigle : "" }}</div>
                                @endif
                                @if ($purchase->farmer && $purchase->farmer->buyer_id)
                                    <div class="text-md font-bold">ACHETEUR</div>
                                    <div class="text-md">{{ $purchase->farmer && $purchase->farmer->buyer ? ($purchase->farmer->buyer->name ?: "{$purchase->farmer->buyer->lastname} {$purchase->farmer->buyer->firstname}") : "" }}</div>
                                @endif
                            </div>
                            <div class="flex flex-col bg-gray-100 p-2 mt-2">
                                <h1 class="text-md font-bold">Matricule</h1>
                                <h1 class="text-md">{{ $purchase->farmer ? $purchase->farmer->identifier : "" }}</h1>
                            </div>
                            <div class="flex flex-col bg-white p-2 mt-2">
                                <h1 class="text-md font-bold">Nom et prénoms</h1>
                                <h1 class="text-md">{{ $purchase->farmer ? "{$purchase->farmer->civility}. {$purchase->farmer->lastname} {$purchase->farmer->firstname}" : "" }}</h1>
                            </div>
                            <div class="flex flex-col bg-gray-100 p-2 mt-2">
                                <h1 class="text-md font-bold">Contact</h1>
                                <h1 class="text-md">{{ $purchase->farmer ? $purchase->farmer->phone : "" }}</h1>
                            </div>
                            <div class="flex flex-col bg-white p-2 mt-2">
                                <h1 class="text-md font-bold">Date et lieu de naissance</h1>
                                <h1 class="text-md">{{ $purchase->farmer ? date('d-m-Y',strtotime($purchase->farmer->birthday))." à {$purchase->farmer->birth_place}" : "" }}</h1>
                            </div>
                            <div class="flex flex-col bg-gray-100 p-2 mt-2">
                                <h1 class="text-md font-bold">Résidence / Délégation</h1>
                                <h1 class="text-md">{{ $purchase->farmer ? "{$purchase->farmer->residence} / {$purchase->farmer->delegation}" : "" }}</h1>
                            </div>
                            <div class="flex flex-col bg-white p-2 mt-2">
                                <h1 class="text-md font-bold">Type d'achat</h1>
                                <h1 class="text-md">
                                    @if($purchase->origin=="ONLINE")
                                        EN LIGNE
                                    @else
                                        HORS LIGNE
                                    @endif
                                </h1>
                                @switch($purchase->status)
                                    @case('PAYE')
                                            <div class="uppercase text-green-600 font-bold">
                                                PAIEMENT EFFECTUÉ
                                            </div>
                                        @if(!empty($purchase->depotventes->toArray()))
                                            <div class="uppercase text-yellow-600 font-bold">
                                                DEPOT VENTE
                                            </div>
                                        @else
                                            <div class="uppercase text-blue-600 font-bold">
                                                VENTE DIRECTE
                                            </div>
                                        @endif
                                    @break

                                    @case('IMPAYE')
                                       
                                        @if(!empty($purchase->depotventes->toArray()))
                                            <div class="uppercase text-red-600 font-bold">
                                                PAIEMENT NON EFFECTUÉ
                                            </div>
                                            <div class="uppercase text-yellow-600 font-bold">
                                                DEPOT VENTE
                                            </div>
                                        @endif
                                        @if(!empty($purchase->paiementFaileds->toArray()))
                                            <div class="uppercase text-red-600 font-bold">
                                                PAIEMENT EN ATTENTE
                                            </div>
                                            <div class="uppercase text-blue-600 font-bold">
                                                VENTE DIRECTE
                                            </div>
                                        @else
                                            <div class="uppercase text-red-600 font-bold">
                                                PAIEMENT EN ATTENTE
                                            </div>
                                            <div class="uppercase text-blue-600 font-bold">
                                                VENTE DIRECTE
                                            </div>
                                        @endif
                                    @break

                                    @case(NULL)
                                        @if(!empty($purchase->depotventes->toArray()))
                                            <div class="uppercase text-red-600 font-bold">
                                                PAIEMENT NON EFFECTUÉ
                                            </div>

                                            <div class="uppercase text-yellow-600 font-bold">
                                                DEPOT VENTE
                                            </div>
                                        @endif

                                        @if(!empty($purchase->paiementFaileds->toArray()))
                                            <div class="uppercase text-red-600 font-bold">
                                                PAIEMENT EN ATTENTE
                                            </div>

                                            <div class="uppercase text-blue-600 font-bold">
                                                VENTE DIRECTE
                                            </div>
                                        @endif
                                       
                                    @break
                                
                                    @default
                                        
                                @endswitch
                                {{--  
                                    @if($purchase->status == 'PAYE')
                                    
                                        @if(!empty($purchase->depotventes->toArray()))
                                        <div class="uppercase text-green-600 font-bold">
                                            Vente Directe
                                        </div>
                                        @endif
                                        <div class="uppercase text-green-600 font-bold">
                                            PAIEMENT EFFECTUÉ
                                        </div>
                                    @elseif(!empty($purchase->depotventes->toArray()))

                                        <div class="uppercase text-red-600 font-bold">
                                            DEPOT VENTE
                                        </div>

                                    @else
                                        <div class="uppercase text-red-600 font-bold">
                                            PAIEMENT EN ATTENTE
                                        </div>
                                    @endif
                                --}}
                            </div>
                            <div class="flex flex-col bg-gray-100 p-2 mt-2">
                                <h1 class="text-md font-bold">Produit</h1>
                                <h1 class="text-md">{{ $purchase->year->speculation->speculation_name }}</h1>
                            </div>
                            <div class="flex flex-col p-2 mt-2">
                                <h1 class="text-md font-bold">Certification</h1>
                                <h1 class="text-md">{{ $purchase->certifications}}</h1>
                            </div>
                            <div class="flex flex-col  p-2 mt-2 text-center">
                                <a onclick="Livewire.emit('openModal', 'reclamation.reclamation-component', { purchaseId: '{{ $purchase->id }}' })" class="btn bg-customPrimary-light text-white py-2 rounded cursor-pointer">
                                    Réclamation 
                                    
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="w-8/12 flex flex-col gray-400">
                    <h1 class="text-xl font-bold">Details de la transaction</h1>
                    <hr>
                    <div class="w-full py-2">
                        <table class="w-full whitespace-nowrap">
                            <tr class="bg-gray-100 hover:bg-gray-200 focus-within:bg-gray-200">
                                <td class="border-t w-full px-6 py-4">
                                    <div class="text-md font-bold">Date de la transaction</div>
                                </td>
                                <td class="border-t w-full px-6 py-4">
                                    {{ date('d-m-Y H:i:s', strtotime($purchase->created_at)) }}
                                </td>
                            </tr>
                            <tr class="bg-white">
                                <td class="border-t w-full px-6 py-4">
                                    <div class="text-md font-bold">Référence de la transaction</div>
                                </td>
                                <td class="border-t w-full px-6 py-4">
                                    {{ $purchase->reference }}
                                </td>
                            </tr>
                            <tr class="bg-gray-100 hover:bg-gray-200 focus-within:bg-gray-200">
                                <td class="border-t w-full px-6 py-4">
                                    <div class="text-md font-bold">Quantité totale (Kg)</div>
                                </td>
                                <td class="border-t w-full px-6 py-4">
                                    {{ $purchase->purchaseItems->reduce(function ($total, $item) {return $total + $item->weight;}, 0) }}
                                </td>
                            </tr>
                            <tr class="bg-white">
                                <td class="border-t w-full px-6 py-4">
                                    <div class="text-md font-bold">Montant réglé via PUSH (FCFA)</div>
                                </td>
                                <td class="border-t w-full px-6 py-4">
                                    {{ format_amount($purchase->amount_push) }}
                                </td>
                            </tr>
                            <tr class="bg-gray-200 hover:bg-gray-200 focus-within:bg-gray-200">
                            <td class="border-t w-full px-6 py-4">
                                    <div class="text-md font-bold">Montant Espèce (FCFA)</div>
                                </td>
                                <td class="border-t w-full px-6 py-4">
                                @if($purchase->depotVentes->first())
                                    {{ format_amount($purchase->cash_amount) }}
                                @else
                                    {{ ($totalAmount = $purchase->purchaseItems->reduce(function ($total, $item) { return $total + $item->amount; }, 0) - $purchase->amount_push) < 0 ? "Les données seront mises à jour une fois la synchronisation du terminal effectuée." : format_amount($totalAmount) }}
                                @endif

                                </td>
                            </tr>
                            <tr class="bg-white">
                                
                                <td class="border-t w-full px-6 py-4">
                                    <div class="text-md font-bold">Montant total (FCFA)</div>
                                </td>
                                <td class="border-t w-full px-6 py-4">
                                    {{ format_amount($purchase->purchaseItems->reduce(function ($total, $item) {return $total + $item->amount;}, 0)) }}
                                </td>
                            </tr>
                            <tr class="bg-gray-200 hover:bg-gray-200 focus-within:bg-gray-200">
                                <td class="border-t w-full px-6 py-4">
                                    <div class="text-md font-bold">Opération effectuée par</div>
                                </td>
                                <td class="border-t w-full px-6 py-4">
                                    {{ $purchase->user ? "{$purchase->user->lastname} {$purchase->user->firstname}" : "" }}
                                </td>
                            </tr>
                        </table>
                        <div class="flex flex-col p-2 mt-5">
                            <h1 class="text-md font-bold">Détails de la pesée des sacs</h1>
                            <hr>
                        </div>
                        <div class="flex flex-col bg-white p-2 mt-2">
                            @if($purchase->purchaseItems->count() > 0)
                                <table class="w-full whitespace-nowrap">
                                    <thead>
                                    <tr class="text-left font-bold">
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
                                                    <td class="border-t w-full px-6 py-4 text-red-500 text-gray-100">{{ $item->code }}</td>
                                                    <td class="border-t w-full px-6 py-4 text-red-500 text-gray-100">{{ number_format($item->weight,2) }}</td>
                                                    <td class="border-t w-full px-6 py-4 text-red-500 text-gray-100">{{ format_amount($item->amount) }}</td>
                                                @else
                                                    <td class="border-t w-full px-6 py-4 ">{{ $item->code }}</td>
                                                    <td class="border-t w-full px-6 py-4">{{ number_format($item->weight,2) }}</td>
                                                    <td class="border-t w-full px-6 py-4">{{ format_amount($item->amount) }}</td>
                                                @endif
                                                
                                                <!-- <td class="border-t w-full px-6 py-4">{{ count($item->verifiedPurchaseItem()->get())==1 ? 'RECEPTIONNÉ' : 'NON RECEPTIONNÉ' }}</td> -->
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
