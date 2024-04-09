@extends('backend.layouts.app')
@section('section-title')
    <a href="{{ route('backend.purchases.index') }}" class="text-customPrimary-normal hover:text-customPrimary-light">Détails de la demande</a>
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
                        <h1 class="text-xl font-bold">Info. sur l'utilisateur</h1>
                        
                        <hr>
                        <div class="py-2">
                            <div class="flex flex-col bg-white p-2 mt-2">
                               <div class="text-md font-bold">{{$recharge_request->user->buyer->name  ?? $recharge_request->user->agribusiness->sigle ?? $recharge_request->user->buyer->lastname.' '.$recharge_request->user->buyer->firstname}}</div>
                               <div class="text-md">{{ $recharge_request->user->lastname.' '.$recharge_request->user->firstname }}</div>
                            </div>
                            <div class="flex flex-col bg-white p-2 mt-2">
                               <div class="text-md">
                               		@if($recharge_request->status==0)
                                    	Demande en attente
                                    @elseif($recharge_request->status==1)
                                    	Demande traitée
                                    @else
                                    	Demande refusée
                                    @endif
                               </div>
                            </div>
                            
                        </div>
                    </div>
                </div>
                <div class="w-8/12 flex flex-col gray-400">
                    <h1 class="text-xl font-bold">Détail de la demande</h1>
                    <hr>
                    <div class="w-full py-2">
                        <table class="w-full whitespace-nowrap">
                            <tr class="bg-gray-100 hover:bg-gray-200 focus-within:bg-gray-200">
                                <td class="border-t w-full px-6 py-4">
                                    <div class="text-md font-bold">Date de la demande</div>
                                </td>
                                <td class="border-t w-full px-6 py-4">
                                    {{ date_format_fr($recharge_request->created_at) }}
                                </td>
                            </tr>
                            <tr class="bg-white hover:bg-gray-200 focus-within:bg-gray-200">
                                <td class="border-t w-full px-6 py-4">
                                    <div class="text-md font-bold">Montant demandé</div>
                                </td>
                                <td class="border-t w-full px-6 py-4">
                                    {{ format_amount($recharge_request->amount) }} FCFA
                                </td>
                            </tr>
                        </table>
                    </div>
                    <div id="mapid"></div>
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
    <script src="https://unpkg.com/leaflet.markercluster@1.4.1/dist/leaflet.markercluster.js" integrity="sha512-/Nsx9X4HebavoBvEBuyp3I7od5tA0UzAxs+j83KgC8PU0kgB4XiK4Lfe4y4cgBtaRJQEIFCW+oC506aPT2L1zw=="
            crossorigin=""></script>

    <script>
        @if ($recharge_request->latitude && $recharge_request->longitude)
        var map = L.map('mapid').setView([{{ $recharge_request->latitude }}, {{ $recharge_request->longitude }}], {{ config('leaflet.zoom_level') }});
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        }).addTo(map);
        var markers = L.markerClusterGroup();
        var marker = L.marker([{{ $recharge_request->latitude }}, {{ $recharge_request->longitude }}])
            .bindPopup(function (layer) {
                return layer.feature.properties.map_popup_content;
            });
        markers.addLayer(marker);
        map.addLayer(markers);
        var theMarker;
        map.on('click', function(e) {
            let latitude = '{{ $recharge_request->latitude }}';
            let longitude = '{{ $recharge_request->longitude }}';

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
