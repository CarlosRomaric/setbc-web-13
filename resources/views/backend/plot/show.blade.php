@extends('backend.layouts.app')
@section('section-title')
    <a href="{{ route('backend.plots.index') }}" class="text-customPrimary-normal hover:text-customPrimary-light">Parcelles /</a>
    Détail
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
                        <h1 class="text-xl font-bold">Info. sur le producteur</h1>
                        <hr>
                        <div class="py-2">
                            @if ($plot->farmer && $plot->farmer->picture)
                                <img class="w-24 h-30" src='{{ asset("storage/{$plot->farmer->picture}") }}' alt="Photo du producteur">
                            @endif
                            <div class="flex flex-col bg-white p-2 mt-2">
                                @if ($plot->farmer && $plot->farmer->agribusiness_id)
                                    <div class="text-md font-bold">COOPERATIVE</div>
                                    <div class="text-md">{{ $plot->farmer->agribusiness ? $plot->farmer->agribusiness->sigle : "" }}</div>
                                @endif
                                @if ($plot->farmer && $plot->farmer->buyer_id)
                                    <div class="text-md font-bold">ACHETEUR</div>
                                    <div class="text-md">{{ $plot->farmer && $plot->farmer->buyer ? ($plot->farmer->buyer->name ?: "{$plot->farmer->buyer->lastname} {$plot->farmer->buyer->firstname}") : "" }}</div>
                                @endif
                            </div>
                            <div class="flex flex-col bg-gray-100 p-2 mt-2">
                                <h1 class="text-md font-bold">Matricule</h1>
                                <h1 class="text-md">{{ $plot->farmer ? $plot->farmer->identifier : "" }}</h1>
                            </div>
                            <div class="flex flex-col bg-white p-2 mt-2">
                                <h1 class="text-md font-bold">Nom et prénoms</h1>
                                <h1 class="text-md">{{ $plot->farmer ? "{$plot->farmer->civility}. {$plot->farmer->lastname} {$plot->farmer->firstname}" : "" }}</h1>
                            </div>
                            <div class="flex flex-col bg-gray-100 p-2 mt-2">
                                <h1 class="text-md font-bold">Contact</h1>
                                <h1 class="text-md">{{ $plot->farmer ? $plot->farmer->phone : "" }}</h1>
                            </div>
                            <div class="flex flex-col bg-white p-2 mt-2">
                                <h1 class="text-md font-bold">Date et lieu de naissance</h1>
                                <h1 class="text-md">{{ $plot->farmer ? custom_date($plot->farmer->birthday)." à {$plot->farmer->birth_place}" : "" }}</h1>
                            </div>
                            <div class="flex flex-col bg-gray-100 p-2 mt-2">
                                <h1 class="text-md font-bold">Résidence / Délégation</h1>
                                <h1 class="text-md">{{ $plot->farmer ? "{$plot->farmer->residence} / {$plot->farmer->delegation}" : "" }}</h1>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="w-8/12 flex flex-col gray-400">
                    <h1 class="text-xl font-bold">Info. sur la parcelle</h1>
                    <hr>
                    <div class="w-1/3 py-2">
                        <div class="flex flex-col bg-white p-2 mt-2">
                            <div class="text-md font-bold">Année de création</div>
                            <div class="text-md">{{ $plot->created_year }}</div>
                        </div>
                        <div class="flex flex-col bg-gray-100 p-2 mt-2">
                            <h1 class="text-md font-bold">Superficie (Ha)</h1>
                            <h1 class="text-md">{{ $plot->area }}</h1>
                        </div>
                        <div class="flex flex-col bg-white p-2 mt-2">
                            <h1 class="text-md font-bold">Produits cultivés</h1>
                            <h1 class="text-md">{{ $plot->speculation ? "{$plot->speculation->speculation_name}" : "" }}</h1>
                        </div>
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
    <script src="https://unpkg.com/leaflet.markercluster@1.4.1/dist/leaflet.markercluster.js"></script>

    <script>
        @if ($plot->latitude && $plot->longitude)
        var map = L.map('mapid').setView([{{ $plot->latitude }}, {{ $plot->longitude }}], {{ config('leaflet.zoom_level') }});
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        }).addTo(map);
        var markers = L.markerClusterGroup();
        var marker = L.marker([{{ $plot->latitude }}, {{ $plot->longitude }}])
            .bindPopup(function (layer) {
                return layer.feature.properties.map_popup_content;
            });
        markers.addLayer(marker);
        map.addLayer(markers);
        var theMarker;
        map.on('click', function(e) {
            let latitude = '{{ $plot->latitude }}';
            let longitude = '{{ $plot->longitude }}';

            if (theMarker != undefined) {
                map.removeLayer(theMarker);
            }

            var popupContent = "Les coordonnées de votre parcelle sont : " + latitude + ", " + longitude + ".";
            theMarker = L.marker([latitude, longitude]).addTo(map);
            theMarker.bindPopup(popupContent)
                .openPopup();
        });
        @endif
    </script>
@endpush
