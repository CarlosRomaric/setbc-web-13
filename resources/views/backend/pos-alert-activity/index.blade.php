@extends('backend.layouts.app')
@section('section-title') <b class="uppercase">Carte des Activités POS</b> @endsection

@push('styles')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.3.1/dist/leaflet.css"
          integrity="sha512-Rksm5RenBEKSKFjgI3a41vrjkw4EVPlJ3+OiI65vTjIdo9brlAacEuKOiQ5OFh7cOI1bkDwLqdLw3Zg0cRJAAQ=="
          crossorigin="" />
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.4.1/dist/MarkerCluster.css" />
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.4.1/dist/MarkerCluster.Default.css" />
@endpush

@section('content')

<div class="bg-white shadow-md rounded-lg p-6">
    <div class="mb-6">
        <h2 class="text-2xl font-bold text-gray-800">Carte des Rechargements et Achats</h2>
        <p class="text-gray-600 mt-2">Visualisation géographique des rechargements et achats en temps réel</p>
    </div>

    <!-- Filters Section -->
    <div class="mb-6 p-4 bg-gray-50 rounded-lg border border-gray-200">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
                <label for="date-filter" class="block text-sm font-medium text-gray-700 mb-2">Date</label>
                <input type="date" id="date-filter" class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-green-500 focus:border-green-500" value="{{ date('Y-m-d') }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Type de données</label>
                <div class="flex gap-4">
                    <label class="inline-flex items-center">
                        <input type="checkbox" id="show-rechargements" class="rounded border-gray-300 text-green-600 shadow-sm focus:border-green-300 focus:ring focus:ring-green-200 focus:ring-opacity-50" checked>
                        <span class="ml-2 text-sm text-gray-700">Rechargements</span>
                    </label>
                    <label class="inline-flex items-center">
                        <input type="checkbox" id="show-purchases" class="rounded border-gray-300 text-blue-600 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 focus:ring-opacity-50" checked>
                        <span class="ml-2 text-sm text-gray-700">Achats</span>
                    </label>
                </div>
            </div>
            <div class="flex items-end">
                <button id="refresh-map" class="w-full px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2">
                    Actualiser
                </button>
            </div>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-gradient-to-br from-green-500 to-green-600 shadow rounded-lg p-6 text-white">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm uppercase opacity-90">Rechargements</p>
                    <h3 class="text-3xl font-bold mt-2" id="total-rechargements">-</h3>
                </div>
                <div class="text-green-200">
                    <svg class="w-12 h-12" fill="currentColor" viewBox="0 0 20 20">
                        <path d="M4 4a2 2 0 00-2 2v4a2 2 0 002 2V6h10a2 2 0 00-2-2H4zm2 6a2 2 0 012-2h8a2 2 0 012 2v4a2 2 0 01-2 2H8a2 2 0 01-2-2v-4zm6 4a2 2 0 100-4 2 2 0 000 4z"/>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-gradient-to-br from-blue-500 to-blue-600 shadow rounded-lg p-6 text-white">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm uppercase opacity-90">Achats</p>
                    <h3 class="text-3xl font-bold mt-2" id="total-purchases">-</h3>
                </div>
                <div class="text-blue-200">
                    <svg class="w-12 h-12" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 2a4 4 0 00-4 4v1H5a1 1 0 00-.994.89l-1 9A1 1 0 004 18h12a1 1 0 00.994-1.11l-1-9A1 1 0 0015 7h-1V6a4 4 0 00-4-4zm2 5V6a2 2 0 10-4 0v1h4zm-6 3a1 1 0 112 0 1 1 0 01-2 0zm7-1a1 1 0 100 2 1 1 0 000-2z" clip-rule="evenodd"/>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-gradient-to-br from-purple-500 to-purple-600 shadow rounded-lg p-6 text-white">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm uppercase opacity-90">Montant Rechargements</p>
                    <h3 class="text-2xl font-bold mt-2" id="total-rechargements-amount">-</h3>
                </div>
                <div class="text-purple-200">
                    <svg class="w-12 h-12" fill="currentColor" viewBox="0 0 20 20">
                        <path d="M8.433 7.418c.155-.103.346-.196.567-.267v1.698a2.305 2.305 0 01-.567-.267C8.07 8.34 8 8.114 8 8c0-.114.07-.34.433-.582zM11 12.849v-1.698c.22.071.412.164.567.267.364.243.433.468.433.582 0 .114-.07.34-.433.582a2.305 2.305 0 01-.567.267z"/>
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-13a1 1 0 10-2 0v.092a4.535 4.535 0 00-1.676.662C6.602 6.234 6 7.009 6 8c0 .99.602 1.765 1.324 2.246.48.32 1.054.545 1.676.662v1.941c-.391-.127-.68-.317-.843-.504a1 1 0 10-1.51 1.31c.562.649 1.413 1.076 2.353 1.253V15a1 1 0 102 0v-.092a4.535 4.535 0 001.676-.662C13.398 13.766 14 12.991 14 12c0-.99-.602-1.765-1.324-2.246A4.535 4.535 0 0011 9.092V7.151c.391.127.68.317.843.504a1 1 0 101.511-1.31c-.563-.649-1.413-1.076-2.354-1.253V5z" clip-rule="evenodd"/>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-gradient-to-br from-orange-500 to-orange-600 shadow rounded-lg p-6 text-white">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm uppercase opacity-90">Montant Achats</p>
                    <h3 class="text-2xl font-bold mt-2" id="total-purchases-amount">-</h3>
                </div>
                <div class="text-orange-200">
                    <svg class="w-12 h-12" fill="currentColor" viewBox="0 0 20 20">
                        <path d="M8.433 7.418c.155-.103.346-.196.567-.267v1.698a2.305 2.305 0 01-.567-.267C8.07 8.34 8 8.114 8 8c0-.114.07-.34.433-.582zM11 12.849v-1.698c.22.071.412.164.567.267.364.243.433.468.433.582 0 .114-.07.34-.433.582a2.305 2.305 0 01-.567.267z"/>
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-13a1 1 0 10-2 0v.092a4.535 4.535 0 00-1.676.662C6.602 6.234 6 7.009 6 8c0 .99.602 1.765 1.324 2.246.48.32 1.054.545 1.676.662v1.941c-.391-.127-.68-.317-.843-.504a1 1 0 10-1.51 1.31c.562.649 1.413 1.076 2.353 1.253V15a1 1 0 102 0v-.092a4.535 4.535 0 001.676-.662C13.398 13.766 14 12.991 14 12c0-.99-.602-1.765-1.324-2.246A4.535 4.535 0 0011 9.092V7.151c.391.127.68.317.843.504a1 1 0 101.511-1.31c-.563-.649-1.413-1.076-2.354-1.253V5z" clip-rule="evenodd"/>
                    </svg>
                </div>
            </div>
        </div>
    </div>

    <!-- Legend -->
    <div class="mb-4 p-4 bg-gray-50 rounded-lg border border-gray-200">
        <h3 class="text-sm font-semibold text-gray-700 mb-3">Légende</h3>
        <div class="flex flex-wrap gap-6">
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 bg-green-500 rounded-full border-2 border-white shadow-lg flex items-center justify-center">
                    <svg class="w-5 h-5 text-white" fill="currentColor" viewBox="0 0 20 20">
                        <path d="M4 4a2 2 0 00-2 2v4a2 2 0 002 2V6h10a2 2 0 00-2-2H4zm2 6a2 2 0 012-2h8a2 2 0 012 2v4a2 2 0 01-2 2H8a2 2 0 01-2-2v-4zm6 4a2 2 0 100-4 2 2 0 000 4z"/>
                    </svg>
                </div>
                <span class="text-sm text-gray-700">Rechargement</span>
            </div>
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 bg-blue-500 rounded-full border-2 border-white shadow-lg flex items-center justify-center">
                    <svg class="w-5 h-5 text-white" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 2a4 4 0 00-4 4v1H5a1 1 0 00-.994.89l-1 9A1 1 0 004 18h12a1 1 0 00.994-1.11l-1-9A1 1 0 0015 7h-1V6a4 4 0 00-4-4zm2 5V6a2 2 0 10-4 0v1h4zm-6 3a1 1 0 112 0 1 1 0 01-2 0zm7-1a1 1 0 100 2 1 1 0 000-2z" clip-rule="evenodd"/>
                    </svg>
                </div>
                <span class="text-sm text-gray-700">Achat</span>
            </div>
        </div>
    </div>

    <!-- Map Container -->
    <div id="map" class="w-full h-[600px] rounded-lg border border-gray-200 shadow-sm"></div>

    <!-- Loading State -->
    <div id="loading-overlay" class="hidden fixed inset-0 bg-gray-900 bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white rounded-lg p-6 shadow-xl">
            <svg class="animate-spin h-12 w-12 mx-auto text-green-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            <p class="mt-4 text-gray-600">Chargement des données...</p>
        </div>
    </div>
</div>

<script src="https://unpkg.com/leaflet@1.3.1/dist/leaflet.js"
        integrity="sha512-/Nsx9X4HebavoBvEBuyp3I7od5tA0UzAxs+j83KgC8PU0kgB4XiK4Lfe4y4cgBtaRJQEIFCW+oC506aPT2L1zw=="
        crossorigin=""></script>
<script src="https://unpkg.com/leaflet.markercluster@1.4.1/dist/leaflet.markercluster.js"></script>

<script>
let map;
let rechargementMarkers;
let purchaseMarkers;

// Côte d'Ivoire center coordinates
const COTE_IVOIRE_CENTER = [7.539989, -5.547080];

function initMap() {
    // Initialize map centered on Côte d'Ivoire with OpenStreetMap
    map = L.map('map').setView(COTE_IVOIRE_CENTER, 7);

    // Add OpenStreetMap tile layer
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        maxZoom: 19
    }).addTo(map);

    // Initialize marker cluster groups
    rechargementMarkers = L.markerClusterGroup({
        iconCreateFunction: function(cluster) {
            return L.divIcon({
                html: '<div class="cluster-icon-green">' + cluster.getChildCount() + '</div>',
                className: 'marker-cluster-green',
                iconSize: L.point(40, 40)
            });
        }
    });

    purchaseMarkers = L.markerClusterGroup({
        iconCreateFunction: function(cluster) {
            return L.divIcon({
                html: '<div class="cluster-icon-blue">' + cluster.getChildCount() + '</div>',
                className: 'marker-cluster-blue',
                iconSize: L.point(40, 40)
            });
        }
    });

    // Load initial data
    loadMapData();
}

// Initialize map when DOM is ready
document.addEventListener('DOMContentLoaded', function() {
    initMap();

    document.getElementById('refresh-map').addEventListener('click', loadMapData);
    document.getElementById('show-rechargements').addEventListener('change', loadMapData);
    document.getElementById('show-purchases').addEventListener('change', loadMapData);
});

function loadMapData() {
    showLoading();

    const date = document.getElementById('date-filter').value;
    const showRechargements = document.getElementById('show-rechargements').checked;
    const showPurchases = document.getElementById('show-purchases').checked;

    // Clear existing markers
    clearMarkers();

    // Fetch data from API
    Promise.all([
        showRechargements ? fetch(`/api/pos-alert/rechargements?date=${date}`).then(r => r.json()) : Promise.resolve({ data: [] }),
        showPurchases ? fetch(`/api/pos-alert/purchases?date=${date}`).then(r => r.json()) : Promise.resolve({ data: [] })
    ])
    .then(([rechargementsData, purchasesData]) => {
        // Update summary cards
        updateSummaryCards(rechargementsData, purchasesData);

        // Add rechargement markers
        if (showRechargements && rechargementsData.data) {
            addRechargementMarkers(rechargementsData.data);
            map.addLayer(rechargementMarkers);
        }

        // Add purchase markers
        if (showPurchases && purchasesData.data) {
            addPurchaseMarkers(purchasesData.data);
            map.addLayer(purchaseMarkers);
        }

        hideLoading();
    })
    .catch(error => {
        console.error('Error loading map data:', error);
        hideLoading();
        alert('Erreur lors du chargement des données');
    });
}

function addRechargementMarkers(rechargements) {
    rechargements.forEach((item, index) => {
        if (!item.latitude || !item.longitude) return;

        // Create custom green icon
        const greenIcon = L.divIcon({
            className: 'custom-marker-green',
            html: `<div style="background-color: #10B981; width: 24px; height: 24px; border-radius: 50%; border: 3px solid white; box-shadow: 0 2px 5px rgba(0,0,0,0.3);"></div>`,
            iconSize: [24, 24],
            iconAnchor: [12, 12]
        });

        const marker = L.marker([parseFloat(item.latitude), parseFloat(item.longitude)], {
            icon: greenIcon,
            title: `Rechargement: ${formatAmount(item.amount)} FCFA`
        });

        const popupContent = `
            <div style="min-width: 200px;">
                <h3 style="font-weight: bold; font-size: 1.1em; color: #10B981; margin-bottom: 8px;">Rechargement</h3>
                <p style="margin: 4px 0; font-size: 0.9em;"><strong>Délégation:</strong> ${item.delegation_name}</p>
                <p style="margin: 4px 0; font-size: 0.9em;"><strong>Coopérative:</strong> ${item.agribusiness_name || 'N/A'}</p>
                <p style="margin: 4px 0; font-size: 0.9em;"><strong>Montant:</strong> ${formatAmount(item.amount)} FCFA</p>
                <p style="margin: 4px 0; font-size: 0.9em;"><strong>Type:</strong> ${item.type || 'N/A'}</p>
                <p style="margin: 4px 0; font-size: 0.9em;"><strong>Date:</strong> ${formatDate(item.created_at)}</p>
            </div>
        `;

        marker.bindPopup(popupContent);
        rechargementMarkers.addLayer(marker);
    });
}

function addPurchaseMarkers(purchases) {
    purchases.forEach((item, index) => {
        if (!item.latitude || !item.longitude) return;

        // Create custom blue icon
        const blueIcon = L.divIcon({
            className: 'custom-marker-blue',
            html: `<div style="background-color: #3B82F6; width: 20px; height: 20px; border-radius: 50%; border: 2px solid white; box-shadow: 0 2px 5px rgba(0,0,0,0.3);"></div>`,
            iconSize: [20, 20],
            iconAnchor: [10, 10]
        });

        const marker = L.marker([parseFloat(item.latitude), parseFloat(item.longitude)], {
            icon: blueIcon,
            title: `Achat: ${formatAmount(item.amount_push)} FCFA`
        });

        const popupContent = `
            <div style="min-width: 200px;">
                <h3 style="font-weight: bold; font-size: 1.1em; color: #3B82F6; margin-bottom: 8px;">Achat</h3>
                <p style="margin: 4px 0; font-size: 0.9em;"><strong>Délégation:</strong> ${item.delegation_name}</p>
                <p style="margin: 4px 0; font-size: 0.9em;"><strong>Producteur:</strong> ${item.farmer_name || 'N/A'}</p>
                <p style="margin: 4px 0; font-size: 0.9em;"><strong>Poids:</strong> ${item.weight || 0} kg</p>
                <p style="margin: 4px 0; font-size: 0.9em;"><strong>Montant Payé (Push):</strong> ${formatAmount(item.amount_push)} FCFA</p>
                <p style="margin: 4px 0; font-size: 0.9em;"><strong>Référence:</strong> ${item.reference || 'N/A'}</p>
                <p style="margin: 4px 0; font-size: 0.9em;"><strong>Date:</strong> ${formatDate(item.created_at)}</p>
            </div>
        `;

        marker.bindPopup(popupContent);
        purchaseMarkers.addLayer(marker);
    });
}

function clearMarkers() {
    if (map.hasLayer(rechargementMarkers)) {
        map.removeLayer(rechargementMarkers);
    }
    if (map.hasLayer(purchaseMarkers)) {
        map.removeLayer(purchaseMarkers);
    }
    rechargementMarkers.clearLayers();
    purchaseMarkers.clearLayers();
}

function updateSummaryCards(rechargementsData, purchasesData) {
    document.getElementById('total-rechargements').textContent = rechargementsData.total || 0;
    document.getElementById('total-purchases').textContent = purchasesData.total || 0;
    document.getElementById('total-rechargements-amount').textContent = formatAmount(rechargementsData.total_amount || 0) + ' FCFA';
    document.getElementById('total-purchases-amount').textContent = formatAmount(purchasesData.total_amount || 0) + ' FCFA';
}

function formatAmount(amount) {
    return new Intl.NumberFormat('fr-FR', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 0
    }).format(amount || 0);
}

function formatDate(dateString) {
    return new Date(dateString).toLocaleString('fr-FR', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit'
    });
}

function showLoading() {
    document.getElementById('loading-overlay').classList.remove('hidden');
}

function hideLoading() {
    document.getElementById('loading-overlay').classList.add('hidden');
}
</script>

<style>
/* Custom marker cluster styles */
.marker-cluster-green div {
    background-color: #10B981;
    color: white;
    border-radius: 50%;
    text-align: center;
    font-weight: bold;
    line-height: 40px;
    border: 3px solid white;
    box-shadow: 0 2px 8px rgba(0,0,0,0.3);
}

.marker-cluster-blue div {
    background-color: #3B82F6;
    color: white;
    border-radius: 50%;
    text-align: center;
    font-weight: bold;
    line-height: 40px;
    border: 3px solid white;
    box-shadow: 0 2px 8px rgba(0,0,0,0.3);
}

/* Custom marker styles */
.custom-marker-green,
.custom-marker-blue {
    background: transparent;
    border: none;
}
</style>

@endsection
