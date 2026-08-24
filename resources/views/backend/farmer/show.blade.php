@extends('backend.layouts.app')
@section('section-title')
    <a href="{{ route('backend.farmers.index') }}" class="text-customPrimary-normal hover:text-customPrimary-light uppercase">Producteurs /</a>
    <b class="uppercase">Détails</b>
@endsection
@push('styles')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.3.1/dist/leaflet.css"
          integrity="sha512-Rksm5RenBEKSKFjgI3a41vrjkw4EVPlJ3+OiI65vTjIdo9brlAacEuKOiQ5OFh7cOI1bkDwLqdLw3Zg0cRJAAQ=="
          crossorigin=""/>
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.4.1/dist/MarkerCluster.css" />
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.4.1/dist/MarkerCluster.Default.css" />

    <style>
        .class-map{ min-height: 300px;z-index: 10; }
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
                            @if ($farmer && $farmer->picture)
                                <img class="w-24 h-30" src='{{ asset("storage/{$farmer->picture}") }}' alt="Photo du producteur">
                            @endif
                            <div class="flex flex-col bg-white p-2 mt-2">
                                @if ($farmer && $farmer->agribusiness_id)
                                    <div class="text-md font-bold">COOPERATIVE</div>
                                    <div class="text-md">{{ $farmer->agribusiness ? $farmer->agribusiness->sigle : "" }}</div>
                                @endif
                                @if ($farmer && $farmer->buyer_id)
                                    <div class="text-md font-bold">ACHETEUR</div>
                                    <div class="text-md">{{ $farmer && $farmer->buyer ? ($farmer->buyer->name ?: "{$farmer->buyer->lastname} {$farmer->buyer->firstname}") : "" }}</div>
                                @endif
                            </div>
                            <div class="flex flex-col bg-gray-100 p-2 mt-2">
                                <h1 class="text-md font-bold">Matricule</h1>
                                <h1 class="text-md">{{ $farmer ? $farmer->identifier : "" }}</h1>
                            </div>
                            <div class="flex flex-col bg-white p-2 mt-2">
                                <h1 class="text-md font-bold">Nom et prénoms</h1>
                                <h1 class="text-md">{{ $farmer ? "{$farmer->civility}. {$farmer->lastname} {$farmer->firstname}" : "" }}</h1>
                            </div>
                            <div class="flex flex-col bg-gray-100 p-2 mt-2">
                                <h1 class="text-md font-bold">Contact</h1>
                                <h1 class="text-md">{{ $farmer ? $farmer->phone : "" }}</h1>
                            </div>
                            <div class="flex flex-col bg-white p-2 mt-2">
                                <h1 class="text-md font-bold">Date et lieu de naissance</h1>
                                <h1 class="text-md">{{ $farmer? date('d-m-Y',strtotime($farmer->birthday))."à$farmer->birth_place":"" }}</h1>
                            </div>
                            <div class="flex flex-col bg-gray-100 p-2 mt-2">
                                <h1 class="text-md font-bold">Résidence / Délégation</h1>
                                <h1 class="text-md">{{ $farmer?"$farmer->residence/$farmer->delegation":"" }}</h1>
                            </div>
                            <div class="flex flex-col bg-white p-2 mt-2">
                                <h1 class="text-md font-bold">Quantité/Quota</h1>
                                <h1 class="text-md">{{ format_amount($farmer->totalWeigthCorrectQuery($farmer->id)) }}/{{ format_amount($farmer->getquotaFarmers()) }} </h1>
                            </div>
                            <div class="flex flex-col bg-white p-2 mt-2">
                                <h1 class="text-md font-bold">Montant total reçu</h1>
                                <h1 class="text-md">{{ format_amount($farmer->totalAmountQuery($farmer->id)) }} <small>FCFA</small></h1>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="w-8/12 flex flex-col gray-400">
                    <h1 class="text-xl font-bold">Liste des transactions</h1>
                    <hr>
                    <div class="py-4">
                        @livewire('farmer.advanced-purchase-filter')
                        <div class="flex justify-end pb-4">
                            <button
                                onclick="Livewire.emit('triggerExport')"
                                type="button"
                                class="inline-flex items-center px-6 py-3 text-sm font-bold whitespace-nowrap text-white transition-all duration-200 rounded-md shadow-sm btn-green hover:bg-white hover:text-[#678635] hover:border-[#678635] border border-gray-400 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2"
                            >
                                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                </svg>
                                Exporter
                            </button>
                        </div>
                        @livewire('farmer.purchase-table', ['farmer' => $farmer->id])
                    </div>

                    <h1 class="text-xl font-bold">Parcelles du producteur</h1>
                    <hr>

                    <div class="py-4">
                        @canany(['PARCELLE AJOUT'])
                            <a onclick="Livewire.emit('openModal', 'plot.create-plot', {{ json_encode(['farmer' => $farmer->id]) }})" class="btn-primary" style="float:right">Ajouer une parcelle <i class="fa fa-plus" ></i></a>
                        @endcanany
                        <br><br><br>
                        @livewire('farmer.plot-table', ['farmer' => $farmer->id])
                    </div>

                    <h4><b>Localisation des parcelles du producteur</b></h4><br>
                    <div class="flex flex-row">
                        <div style="width: 100%;"><div id="mapid" class="class-map"></div></div>
                    </div>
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

        @foreach($farmer->plot as $plot)
            @if ($plot->latitude && $plot->longitude)
                var map = L.map('mapid').setView([{{ $plot->latitude }}, {{ $plot->longitude }}], {{ config('leaflet.zoom_level') }});
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
                }).addTo(map);
                @break
            @endif
        @endforeach

        var markers = L.markerClusterGroup();
        var popupContent;
        let marker;

        @foreach($farmer->plot as $plot)
            @if ($plot->latitude && $plot->longitude)

                marker = L.marker([{{ $plot->latitude }}, {{ $plot->longitude }}])
                .bindPopup(function (layer) {
                    return layer.feature.properties.map_popup_content;
                });


                map.on('click', function(e) {

                    let latitude = '{{ $plot->latitude }}';
                    let longitude = '{{ $plot->longitude }}';

                    let theMarker;
                    popupContent = "Les coordonnées de votre parcelle sont : " + latitude + ", " + longitude + ".";
                    theMarker = L.marker([latitude, longitude]).addTo(map);
                    theMarker.bindPopup(popupContent).openPopup();

                });
                markers.addLayer(marker);

            @endif
        @endforeach

        map.addLayer(markers);

    </script>
@endpush
