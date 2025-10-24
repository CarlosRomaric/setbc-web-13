@extends('backend.layouts.app')
@section('section-title') <b class="uppercase">Statistiques KPI</b> @endsection

@section('content')

<div class="bg-white shadow-md rounded-lg p-6">
    <!-- Delegation Filter -->
    <div class="mb-6 p-4 bg-gray-50 rounded-lg border border-gray-200">
        <div class="flex items-center gap-4 mb-3">
            <label for="delegation-filter" class="text-sm font-medium text-gray-700 whitespace-nowrap">Filtrer par délégation:</label>
            <select id="delegation-filter" class="flex-1 px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-green-500 focus:border-green-500">
                <option value="">Toutes les délégations</option>
                @foreach($delegations as $delegation)
                    <option value="{{ $delegation->id }}">{{ $delegation->delegation_name }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex items-center gap-4">
            <label for="cooperative-filter" class="text-sm font-medium text-gray-700 whitespace-nowrap">Filtre coopératives:</label>
            <input type="text" id="cooperative-filter" class="flex-1 px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-100 text-gray-600 text-sm" readonly placeholder="Aucun filtre appliqué">
            <button id="push-agri-filter-btn" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 text-sm font-medium whitespace-nowrap">
                Push Agri 2025
            </button>
            <button id="clear-cooperative-filter-btn" class="hidden px-4 py-2 bg-gray-500 text-white rounded-md hover:bg-gray-600 focus:outline-none focus:ring-2 focus:ring-gray-400 focus:ring-offset-2 text-sm font-medium">
                Réinitialiser
            </button>
        </div>
    </div>

    <!-- Tabs Navigation -->
    <div class="mb-6 border-b border-gray-200">
        <nav class="flex flex-wrap items-center justify-between" id="tabs">
            <div class="flex space-x-4 mb-4 md:mb-0">
                <button class="tab-button px-4 py-2 text-sm font-medium border-b-2 border-green-600 text-green-600 focus:outline-none" data-period="today">
                    Aujourd'hui
                </button>
                <button class="tab-button px-4 py-2 text-sm font-medium text-gray-500 hover:text-gray-700 border-b-2 border-transparent hover:border-gray-300 focus:outline-none" data-period="yesterday">
                    Hier
                </button>
                <button class="tab-button px-4 py-2 text-sm font-medium text-gray-500 hover:text-gray-700 border-b-2 border-transparent hover:border-gray-300 focus:outline-none" data-period="last_week">
                    Semaine Dernière
                </button>
                <button class="tab-button px-4 py-2 text-sm font-medium text-gray-500 hover:text-gray-700 border-b-2 border-transparent hover:border-gray-300 focus:outline-none" data-period="last_month">
                    Mois Dernier
                </button>
                <button class="tab-button px-4 py-2 text-sm font-medium text-gray-500 hover:text-gray-700 border-b-2 border-transparent hover:border-gray-300 focus:outline-none" data-period="custom" id="custom-tab">
                    Personnalisé
                </button>
            </div>
            <div class="flex items-center gap-2">
                <button id="show-graphs-btn" class="px-4 py-2 text-sm font-medium bg-indigo-600 text-white rounded-md hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                    <span class="inline-flex items-center gap-2">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M2 11a1 1 0 011-1h2a1 1 0 011 1v5a1 1 0 01-1 1H3a1 1 0 01-1-1v-5zM8 7a1 1 0 011-1h2a1 1 0 011 1v9a1 1 0 01-1 1H9a1 1 0 01-1-1V7zM14 4a1 1 0 011-1h2a1 1 0 011 1v12a1 1 0 01-1 1h-2a1 1 0 01-1-1V4z"/>
                        </svg>
                        Graphiques
                    </span>
                </button>
            </div>
        </nav>
    </div>

    <!-- Custom Date Range Picker -->
    <div id="custom-date-picker" class="hidden mb-6 p-4 bg-gray-50 rounded-lg border border-gray-200">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
            <div>
                <label for="start-date" class="block text-sm font-medium text-gray-700 mb-2">Date de début</label>
                <input type="date" id="start-date" class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-green-500 focus:border-green-500">
            </div>
            <div>
                <label for="end-date" class="block text-sm font-medium text-gray-700 mb-2">Date de fin</label>
                <input type="date" id="end-date" class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-green-500 focus:border-green-500">
            </div>
            <div>
                <button id="apply-custom-dates" class="w-full px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2">
                    Appliquer
                </button>
            </div>
        </div>
    </div>

    <!-- Graphs Modal -->
    <div id="graphs-modal" class="hidden mb-6 bg-white border border-gray-200 rounded-lg shadow-sm p-6">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h3 class="text-lg font-semibold text-gray-800">Évolution des KPIs depuis le début de la campagne</h3>
                <p class="text-sm text-gray-500 mt-1">Campagne 2025-2026 (depuis le 01/10/2025)</p>
            </div>
            <button id="close-graphs-btn" class="text-gray-400 hover:text-gray-600">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        <!-- Graph Tabs -->
        <div class="mb-4 border-b border-gray-200">
            <nav class="flex space-x-4">
                <button class="graph-tab-button px-4 py-2 text-sm font-medium border-b-2 border-indigo-600 text-indigo-600 focus:outline-none" data-graph="purchases">
                    Achats
                </button>
                <button class="graph-tab-button px-4 py-2 text-sm font-medium text-gray-500 hover:text-gray-700 border-b-2 border-transparent hover:border-gray-300 focus:outline-none" data-graph="amounts">
                    Montants
                </button>
                <button class="graph-tab-button px-4 py-2 text-sm font-medium text-gray-500 hover:text-gray-700 border-b-2 border-transparent hover:border-gray-300 focus:outline-none" data-graph="farmers">
                    Producteurs
                </button>
                <button class="graph-tab-button px-4 py-2 text-sm font-medium text-gray-500 hover:text-gray-700 border-b-2 border-transparent hover:border-gray-300 focus:outline-none" data-graph="rechargements">
                    Rechargements
                </button>
            </nav>
        </div>

        <!-- Graph Controls -->
        <div id="graph-controls" class="hidden mb-4 flex items-center justify-between gap-4 bg-white p-4 rounded-lg border border-gray-200">
            <div class="flex items-center gap-4 flex-1">
                <div class="flex items-center gap-2 text-sm">
                    <label class="font-medium text-gray-700">Sélection:</label>
                    <span id="selected-range-display" class="text-gray-600">Cliquez et glissez sur le graphique pour sélectionner une plage</span>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <button id="apply-graph-filter-btn" class="hidden px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 text-sm font-medium">
                    Appliquer le filtre
                </button>
                <button id="reset-zoom-btn" class="hidden px-4 py-2 bg-gray-200 text-gray-700 rounded-md hover:bg-gray-300 focus:outline-none text-sm font-medium">
                    Réinitialiser le zoom
                </button>
            </div>
        </div>

        <!-- Graph Container -->
        <div class="bg-gray-50 rounded-lg p-4" style="height: 400px;">
            <!-- Graph Loading State -->
            <div id="graph-loading" class="hidden flex items-center justify-center h-full">
                <div class="text-center">
                    <svg class="animate-spin h-12 w-12 mx-auto text-indigo-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <p class="mt-4 text-gray-600 text-sm">Chargement des données...</p>
                </div>
            </div>
            <canvas id="kpi-chart" class="hidden"></canvas>
        </div>
    </div>

    <!-- Loading State -->
    <div id="loading-state" class="text-center py-12">
        <svg class="animate-spin h-12 w-12 mx-auto text-green-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        <p class="mt-4 text-gray-600">Chargement des statistiques...</p>
    </div>

    <!-- Content Container -->
    <div id="content-container" class="hidden">
        <!-- Date Range Display -->
        <div class="mb-6 p-4 bg-gray-50 rounded-lg">
            <div class="flex items-center justify-between flex-wrap gap-4">
                <div>
                    <h3 class="text-sm font-medium text-gray-700">Période</h3>
                    <p class="text-lg font-semibold text-gray-900" id="period-display">-</p>
                </div>
                <div class="text-right">
                    <p class="text-sm text-gray-500" id="date-range-display">-</p>
                    <p class="text-xs text-gray-500 mt-1">
                        <span class="inline-flex items-center gap-1">
                            <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M12.293 5.293a1 1 0 011.414 0l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414-1.414L14.586 11H3a1 1 0 110-2h11.586l-2.293-2.293a1 1 0 010-1.414z" clip-rule="evenodd"/>
                            </svg>
                            <span>Comparé à: <span id="comparison-period-display" class="font-medium">-</span></span>
                        </span>
                    </p>
                    <div class="flex items-center gap-2 mt-1 justify-end">
                        <span id="cache-indicator" class="inline-flex items-center gap-1 text-xs text-gray-600">
                            <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z" clip-rule="evenodd"/>
                            </svg>
                            <span id="cache-timestamp">-</span>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Statistics Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <!-- Total Purchases -->
            <div class="bg-gradient-to-br from-blue-500 to-blue-600 shadow rounded-lg p-6 text-white">
                <div class="flex items-center justify-between mb-3">
                    <div class="flex-1">
                        <p class="text-sm uppercase opacity-90">Total Achats</p>
                        <div class="flex items-baseline gap-2">
                            <h3 class="text-3xl font-bold mt-2" id="total-purchases">-</h3>
                            <span id="total-purchases-trend" class="text-sm font-semibold"></span>
                        </div>
                    </div>
                    <div class="text-blue-200">
                        <svg class="w-12 h-12" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M3 1a1 1 0 000 2h1.22l.305 1.222a.997.997 0 00.01.042l1.358 5.43-.893.892C3.74 11.846 4.632 14 6.414 14H15a1 1 0 000-2H6.414l1-1H14a1 1 0 00.894-.553l3-6A1 1 0 0017 3H6.28l-.31-1.243A1 1 0 005 1H3zM16 16.5a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zM6.5 18a1.5 1.5 0 100-3 1.5 1.5 0 000 3z"/>
                        </svg>
                    </div>
                </div>
                <div class="border-t border-blue-400 pt-3 mt-2">
                    <div class="flex justify-between items-center text-sm opacity-90 mb-1">
                        <span>100% Espèces:</span>
                        <span class="font-semibold" id="cash-only-purchases">-</span>
                    </div>
                    <div class="flex justify-between items-center text-sm opacity-90">
                        <span>Avec Push:</span>
                        <span class="font-semibold" id="with-push-purchases">-</span>
                    </div>
                </div>
            </div>

            <!-- Unique Cooperatives -->
            <div class="bg-gradient-to-br from-green-500 to-green-600 shadow rounded-lg p-6 text-white">
                <div class="flex items-center justify-between">
                    <div class="flex-1">
                        <p class="text-sm uppercase opacity-90">Coopératives Uniques Impactées</p>
                        <div class="flex items-baseline gap-2">
                            <h3 class="text-3xl font-bold mt-2" id="unique-cooperatives">-</h3>
                            <span id="unique-cooperatives-trend" class="text-sm font-semibold"></span>
                        </div>
                    </div>
                    <div class="text-green-200">
                        <svg class="w-12 h-12" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M13 6a3 3 0 11-6 0 3 3 0 016 0zM18 8a2 2 0 11-4 0 2 2 0 014 0zM14 15a4 4 0 00-8 0v3h8v-3zM6 8a2 2 0 11-4 0 2 2 0 014 0zM16 18v-3a5.972 5.972 0 00-.75-2.906A3.005 3.005 0 0119 15v3h-3zM4.75 12.094A5.973 5.973 0 004 15v3H1v-3a3 3 0 013.75-2.906z"/>
                        </svg>
                    </div>
                </div>
            </div>

            <!-- Unique Farmers -->
            <div class="bg-gradient-to-br from-yellow-500 to-yellow-600 shadow rounded-lg p-6 text-white">
                <div class="flex items-center justify-between mb-3">
                    <div class="flex-1">
                        <p class="text-sm uppercase opacity-90">Producteurs Uniques Impactés</p>
                        <div class="flex items-baseline gap-2">
                            <h3 class="text-3xl font-bold mt-2" id="unique-farmers">-</h3>
                            <span id="unique-farmers-trend" class="text-sm font-semibold"></span>
                        </div>
                    </div>
                    <div class="text-yellow-200">
                        <svg class="w-12 h-12" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                </div>
                <div class="border-t border-yellow-400 pt-3 mt-2">
                    <div class="flex justify-between items-center text-sm opacity-90 mb-1">
                        <span>Pré-enregistrés:</span>
                        <span class="font-semibold" id="pre-registered-farmers">-</span>
                    </div>
                    <div class="flex justify-between items-center text-sm opacity-90">
                        <span>Avec Card CCC:</span>
                        <span class="font-semibold" id="registered-farmers">-</span>
                    </div>
                </div>
            </div>

            <!-- Cacao Trace -->
            <div class="bg-gradient-to-br from-purple-500 to-purple-600 shadow rounded-lg p-6 text-white">
                <div class="flex items-center justify-between mb-3">
                    <div class="flex-1">
                        <p class="text-sm uppercase opacity-90">Cacao Trace</p>
                        <div class="flex items-baseline gap-2">
                            <h3 class="text-3xl font-bold mt-2" id="total-weight">-</h3>
                            <span id="total-amount-trend" class="text-sm font-semibold"></span>
                        </div>
                        <p class="text-sm mt-1 opacity-90">Tonnes</p>
                    </div>
                    <div class="text-purple-200">
                        <svg class="w-12 h-12" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M8.433 7.418c.155-.103.346-.196.567-.267v1.698a2.305 2.305 0 01-.567-.267C8.07 8.34 8 8.114 8 8c0-.114.07-.34.433-.582zM11 12.849v-1.698c.22.071.412.164.567.267.364.243.433.468.433.582 0 .114-.07.34-.433.582a2.305 2.305 0 01-.567.267z"/>
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-13a1 1 0 10-2 0v.092a4.535 4.535 0 00-1.676.662C6.602 6.234 6 7.009 6 8c0 .99.602 1.765 1.324 2.246.48.32 1.054.545 1.676.662v1.941c-.391-.127-.68-.317-.843-.504a1 1 0 10-1.51 1.31c.562.649 1.413 1.076 2.353 1.253V15a1 1 0 102 0v-.092a4.535 4.535 0 001.676-.662C13.398 13.766 14 12.991 14 12c0-.99-.602-1.765-1.324-2.246A4.535 4.535 0 0011 9.092V7.151c.391.127.68.317.843.504a1 1 0 101.511-1.31c-.563-.649-1.413-1.076-2.354-1.253V5z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                </div>
                <div class="border-t border-purple-400 pt-3 mt-2">
                    <div class="flex justify-between items-center text-sm opacity-90">
                        <span>Valeur équivalente:</span>
                        <span class="font-semibold" id="total-amount">-</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Payment Statistics -->
        <div class="mb-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">Statistiques de Paiement</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white border border-gray-200 rounded-lg p-6 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div class="flex-1">
                            <p class="text-sm text-gray-600 uppercase">Paiement Push</p>
                            <div class="flex items-baseline gap-2">
                                <h4 class="text-2xl font-bold text-gray-900 mt-2" id="push-amount">-</h4>
                                <span id="push-amount-trend" class="text-sm font-semibold"></span>
                            </div>
                            <p class="text-sm text-gray-500 mt-1">FCFA</p>
                        </div>
                        <div class="text-green-500">
                            <svg class="w-10 h-10" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M4 4a2 2 0 00-2 2v1h16V6a2 2 0 00-2-2H4z"/>
                                <path fill-rule="evenodd" d="M18 9H2v5a2 2 0 002 2h12a2 2 0 002-2V9zM4 13a1 1 0 011-1h1a1 1 0 110 2H5a1 1 0 01-1-1zm5-1a1 1 0 100 2h1a1 1 0 100-2H9z" clip-rule="evenodd"/>
                            </svg>
                        </div>
                    </div>
                </div>

                <div class="bg-white border border-gray-200 rounded-lg p-6 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div class="flex-1">
                            <p class="text-sm text-gray-600 uppercase">Paiement Espèces</p>
                            <div class="flex items-baseline gap-2">
                                <h4 class="text-2xl font-bold text-gray-900 mt-2" id="cash-amount">-</h4>
                                <span id="cash-amount-trend" class="text-sm font-semibold"></span>
                            </div>
                            <p class="text-sm text-gray-500 mt-1">FCFA</p>
                        </div>
                        <div class="text-yellow-500">
                            <svg class="w-10 h-10" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M4 4a2 2 0 00-2 2v4a2 2 0 002 2V6h10a2 2 0 00-2-2H4zm2 6a2 2 0 012-2h8a2 2 0 012 2v4a2 2 0 01-2 2H8a2 2 0 01-2-2v-4zm6 4a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd"/>
                            </svg>
                        </div>
                    </div>
                </div>

                <div class="bg-white border border-gray-200 rounded-lg p-6 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div class="flex-1">
                            <p class="text-sm text-gray-600 uppercase">Dépôt Vente</p>
                            <div class="flex items-baseline gap-2">
                                <h4 class="text-2xl font-bold text-gray-900 mt-2" id="depot-vente-amount">-</h4>
                                <span id="depot-vente-amount-trend" class="text-sm font-semibold"></span>
                            </div>
                            <p class="text-sm text-gray-500 mt-1">FCFA</p>
                        </div>
                        <div class="text-orange-500">
                            <svg class="w-10 h-10" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M4 3a2 2 0 100 4h12a2 2 0 100-4H4z"/>
                                <path fill-rule="evenodd" d="M3 8h14v7a2 2 0 01-2 2H5a2 2 0 01-2-2V8zm5 3a1 1 0 011-1h2a1 1 0 110 2H9a1 1 0 01-1-1z" clip-rule="evenodd"/>
                            </svg>
                        </div>
                    </div>
                </div>

                <div class="bg-white border border-gray-200 rounded-lg p-6 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-600 uppercase">Pourcentage Push</p>
                            <h4 class="text-2xl font-bold text-gray-900 mt-2" id="push-percentage">-</h4>
                            <p class="text-sm text-gray-500 mt-1">%</p>
                        </div>
                        <div class="text-blue-500">
                            <svg class="w-10 h-10" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M2 11a1 1 0 011-1h2a1 1 0 011 1v5a1 1 0 01-1 1H3a1 1 0 01-1-1v-5zM8 7a1 1 0 011-1h2a1 1 0 011 1v9a1 1 0 01-1 1H9a1 1 0 01-1-1V7zM14 4a1 1 0 011-1h2a1 1 0 011 1v12a1 1 0 01-1 1h-2a1 1 0 01-1-1V4z"/>
                            </svg>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Rechargement Statistics -->
        <div class="mb-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">Statistiques de Rechargement</h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="bg-white border border-gray-200 rounded-lg p-6 shadow-sm">
                    <div class="flex items-center justify-between mb-4">
                        <div class="flex-1">
                            <p class="text-sm text-gray-600 uppercase">Total Rechargement</p>
                            <div class="flex items-baseline gap-2">
                                <h4 class="text-2xl font-bold text-gray-900 mt-2" id="total-rechargement">-</h4>
                                <span id="total-rechargement-trend" class="text-sm font-semibold"></span>
                            </div>
                            <p class="text-sm text-gray-500 mt-1">FCFA</p>
                        </div>
                        <div class="text-indigo-500">
                            <svg class="w-10 h-10" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M4 4a2 2 0 00-2 2v4a2 2 0 002 2V6h10a2 2 0 00-2-2H4zm2 6a2 2 0 012-2h8a2 2 0 012 2v4a2 2 0 01-2 2H8a2 2 0 01-2-2v-4zm6 4a2 2 0 100-4 2 2 0 000 4z"/>
                            </svg>
                        </div>
                    </div>

                    <!-- Top 5 Delegations for Total Rechargement -->
                    <div class="border-t border-gray-200 pt-4 mt-4">
                        <button onclick="toggleDelegations('total-rechargement')" class="flex items-center justify-between w-full text-left">
                            <h5 class="text-xs font-semibold text-gray-700 uppercase">Top 5 Délégations</h5>
                            <svg id="total-rechargement-icon" class="w-4 h-4 text-gray-500 transition-transform rotate-180" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd"/>
                            </svg>
                        </button>
                        <div id="total-rechargement-table" class="overflow-x-auto mt-3 hidden">
                            <table class="min-w-full text-xs">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-2 py-1 text-left text-xs font-medium text-gray-500">#</th>
                                        <th class="px-2 py-1 text-left text-xs font-medium text-gray-500">Délégation</th>
                                        <th class="px-2 py-1 text-right text-xs font-medium text-gray-500">Montant</th>
                                    </tr>
                                </thead>
                                <tbody id="top-total-rechargement-delegations-body" class="divide-y divide-gray-100">
                                    <!-- Data will be inserted here -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="bg-white border border-gray-200 rounded-lg p-6 shadow-sm">
                    <div class="flex items-center justify-between mb-4">
                        <div class="flex-1">
                            <p class="text-sm text-gray-600 uppercase">Rechargement Banque</p>
                            <div class="flex items-baseline gap-2">
                                <h4 class="text-2xl font-bold text-gray-900 mt-2" id="bank-rechargement">-</h4>
                                <span id="bank-rechargement-trend" class="text-sm font-semibold"></span>
                            </div>
                            <p class="text-sm text-gray-500 mt-1">FCFA</p>
                        </div>
                        <div class="text-cyan-500">
                            <svg class="w-10 h-10" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M10.707 2.293a1 1 0 00-1.414 0l-7 7a1 1 0 001.414 1.414L4 10.414V17a1 1 0 001 1h2a1 1 0 001-1v-2a1 1 0 011-1h2a1 1 0 011 1v2a1 1 0 001 1h2a1 1 0 001-1v-6.586l.293.293a1 1 0 001.414-1.414l-7-7z"/>
                            </svg>
                        </div>
                    </div>

                    <!-- Top 5 Delegations for Bank Rechargement -->
                    <div class="border-t border-gray-200 pt-4 mt-4">
                        <button onclick="toggleDelegations('bank-rechargement')" class="flex items-center justify-between w-full text-left">
                            <h5 class="text-xs font-semibold text-gray-700 uppercase">Top 5 Délégations</h5>
                            <svg id="bank-rechargement-icon" class="w-4 h-4 text-gray-500 transition-transform rotate-180" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd"/>
                            </svg>
                        </button>
                        <div id="bank-rechargement-table" class="overflow-x-auto mt-3 hidden">
                            <table class="min-w-full text-xs">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-2 py-1 text-left text-xs font-medium text-gray-500">#</th>
                                        <th class="px-2 py-1 text-left text-xs font-medium text-gray-500">Délégation</th>
                                        <th class="px-2 py-1 text-right text-xs font-medium text-gray-500">Montant</th>
                                    </tr>
                                </thead>
                                <tbody id="top-bank-delegations-body" class="divide-y divide-gray-100">
                                    <!-- Data will be inserted here -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="bg-white border border-gray-200 rounded-lg p-6 shadow-sm">
                    <div class="flex items-center justify-between mb-4">
                        <div class="flex-1">
                            <p class="text-sm text-gray-600 uppercase">Rechargement POS</p>
                            <div class="flex items-baseline gap-2">
                                <h4 class="text-2xl font-bold text-gray-900 mt-2" id="pos-rechargement">-</h4>
                                <span id="pos-rechargement-trend" class="text-sm font-semibold"></span>
                            </div>
                            <p class="text-sm text-gray-500 mt-1">FCFA</p>
                        </div>
                        <div class="text-teal-500">
                            <svg class="w-10 h-10" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M10 2a4 4 0 00-4 4v1H5a1 1 0 00-.994.89l-1 9A1 1 0 004 18h12a1 1 0 00.994-1.11l-1-9A1 1 0 0015 7h-1V6a4 4 0 00-4-4zm2 5V6a2 2 0 10-4 0v1h4zm-6 3a1 1 0 112 0 1 1 0 01-2 0zm7-1a1 1 0 100 2 1 1 0 000-2z" clip-rule="evenodd"/>
                            </svg>
                        </div>
                    </div>

                    <!-- Top 5 Delegations for POS -->
                    <div class="border-t border-gray-200 pt-4 mt-4">
                        <button onclick="toggleDelegations('pos-rechargement')" class="flex items-center justify-between w-full text-left">
                            <h5 class="text-xs font-semibold text-gray-700 uppercase">Top 5 Délégations</h5>
                            <svg id="pos-rechargement-icon" class="w-4 h-4 text-gray-500 transition-transform rotate-180" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd"/>
                            </svg>
                        </button>
                        <div id="pos-rechargement-table" class="overflow-x-auto mt-3 hidden">
                            <table class="min-w-full text-xs">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-2 py-1 text-left text-xs font-medium text-gray-500">#</th>
                                        <th class="px-2 py-1 text-left text-xs font-medium text-gray-500">Délégation</th>
                                        <th class="px-2 py-1 text-right text-xs font-medium text-gray-500">Montant</th>
                                    </tr>
                                </thead>
                                <tbody id="top-pos-delegations-body" class="divide-y divide-gray-100">
                                    <!-- Data will be inserted here -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Top Cooperatives -->
        <div class="mb-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-semibold text-gray-800">Top 10 Coopératives</h3>
                <div class="flex items-center gap-3">
                    <span class="text-sm text-gray-600">Trier par Montant Push</span>
                    <button id="toggle-sort-cooperatives" class="relative inline-flex h-6 w-11 items-center rounded-full bg-gray-200 transition-colors focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2" role="switch" aria-checked="false">
                        <span class="inline-block h-4 w-4 transform rounded-full bg-white shadow-lg transition-transform translate-x-1"></span>
                    </button>
                </div>
            </div>
            <div class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">#</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Coopérative</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Délégation</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Montant Total</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Montant Push</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Producteurs</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="top-cooperatives-body" class="bg-white divide-y divide-gray-200">
                            <!-- Data will be inserted here -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal for Farmers List -->
<div id="farmers-modal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-11/12 md:w-3/4 lg:w-1/2 shadow-lg rounded-md bg-white">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-lg font-semibold text-gray-900" id="modal-title">Producteurs</h3>
            <button onclick="closeFarmersModal()" class="text-gray-400 hover:text-gray-600">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>
        <div class="max-h-96 overflow-y-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50 sticky top-0">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Nom</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Identifiant</th>
                    </tr>
                </thead>
                <tbody id="farmers-modal-body" class="bg-white divide-y divide-gray-200">
                    <!-- Data will be inserted here -->
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal for Cooperative Details -->
<div id="cooperative-details-modal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50">
    <div class="relative top-10 mx-auto p-6 border w-11/12 max-w-7xl shadow-lg rounded-md bg-white mb-10">
        <div class="flex items-center justify-between mb-6">
            <div>
                <h3 class="text-2xl font-bold text-gray-900" id="cooperative-detail-title">Détails Coopérative</h3>
                <p class="text-sm text-gray-500 mt-1" id="cooperative-detail-period">-</p>
            </div>
            <button onclick="closeCooperativeDetailsModal()" class="text-gray-400 hover:text-gray-600">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        <!-- Loading State -->
        <div id="cooperative-details-loading" class="text-center py-12">
            <svg class="animate-spin h-12 w-12 mx-auto text-blue-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            <p class="mt-4 text-gray-600">Chargement des détails...</p>
        </div>

        <!-- Content -->
        <div id="cooperative-details-content" class="hidden">
            <!-- First Row: Purchases, Farmers, Weight/Value -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                <!-- Purchases Card -->
                <div class="bg-white border border-gray-200 rounded-lg p-6 shadow-sm">
                    <h4 class="text-sm font-semibold text-gray-700 uppercase mb-4">Achats</h4>
                    <div class="mb-3">
                        <p class="text-3xl font-bold text-blue-600" id="detail-total-purchases">-</p>
                        <p class="text-sm text-gray-500">Total des achats</p>
                    </div>
                    <div class="border-t border-gray-200 pt-3 space-y-2">
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-600">100% Espèces:</span>
                            <span class="text-sm font-semibold text-gray-900" id="detail-cash-only-purchases">-</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-600">Avec Push:</span>
                            <span class="text-sm font-semibold text-gray-900" id="detail-with-push-purchases">-</span>
                        </div>
                    </div>
                </div>

                <!-- Farmers Card -->
                <div class="bg-white border border-gray-200 rounded-lg p-6 shadow-sm">
                    <h4 class="text-sm font-semibold text-gray-700 uppercase mb-4">Producteurs Uniques</h4>
                    <div class="mb-3">
                        <p class="text-3xl font-bold text-green-600" id="detail-unique-farmers">-</p>
                        <p class="text-sm text-gray-500">Total impactés</p>
                    </div>
                    <div class="border-t border-gray-200 pt-3 space-y-2">
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-600">Avec Card CCC:</span>
                            <span class="text-sm font-semibold text-gray-900" id="detail-with-card-ccc">-</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-600">Pré-enregistrés:</span>
                            <span class="text-sm font-semibold text-gray-900" id="detail-pre-registered">-</span>
                        </div>
                    </div>
                </div>

                <!-- Weight/Value Card -->
                <div class="bg-white border border-gray-200 rounded-lg p-6 shadow-sm">
                    <h4 class="text-sm font-semibold text-gray-700 uppercase mb-4">Poids & Valeur</h4>
                    <div class="mb-3">
                        <p class="text-3xl font-bold text-purple-600" id="detail-total-weight">-</p>
                        <p class="text-sm text-gray-500">Tonnes</p>
                    </div>
                    <div class="border-t border-gray-200 pt-3">
                        <div class="flex justify-between items-center">
                            <span class="text-sm text-gray-600">Valeur équivalente:</span>
                            <span class="text-sm font-semibold text-gray-900" id="detail-equivalent-value">-</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Second Row: Payment Statistics -->
            <div class="mb-6">
                <h4 class="text-lg font-semibold text-gray-800 mb-4">Statistiques de Paiement</h4>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div class="bg-white border border-gray-200 rounded-lg p-4 shadow-sm">
                        <p class="text-xs text-gray-600 uppercase mb-1">Paiement Push</p>
                        <p class="text-xl font-bold text-green-600" id="detail-push-amount">-</p>
                        <p class="text-xs text-gray-500 mt-1">FCFA</p>
                    </div>
                    <div class="bg-white border border-gray-200 rounded-lg p-4 shadow-sm">
                        <p class="text-xs text-gray-600 uppercase mb-1">Paiement Espèces</p>
                        <p class="text-xl font-bold text-yellow-600" id="detail-cash-amount">-</p>
                        <p class="text-xs text-gray-500 mt-1">FCFA</p>
                    </div>
                    <div class="bg-white border border-gray-200 rounded-lg p-4 shadow-sm">
                        <p class="text-xs text-gray-600 uppercase mb-1">Dépôt Vente</p>
                        <p class="text-xl font-bold text-orange-600" id="detail-depot-vente-amount">-</p>
                        <p class="text-xs text-gray-500 mt-1">FCFA</p>
                    </div>
                    <div class="bg-white border border-gray-200 rounded-lg p-4 shadow-sm">
                        <p class="text-xs text-gray-600 uppercase mb-1">Pourcentage Push</p>
                        <p class="text-xl font-bold text-blue-600" id="detail-push-percentage">-</p>
                        <p class="text-xs text-gray-500 mt-1">%</p>
                    </div>
                </div>
            </div>

            <!-- Third Row: Rechargement Statistics -->
            <div class="mb-6">
                <h4 class="text-lg font-semibold text-gray-800 mb-4">Rechargements</h4>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="bg-white border border-gray-200 rounded-lg p-4 shadow-sm">
                        <p class="text-xs text-gray-600 uppercase mb-1">Rechargement Banque</p>
                        <p class="text-2xl font-bold text-cyan-600" id="detail-bank-rechargement">-</p>
                        <p class="text-xs text-gray-500 mt-1">FCFA</p>
                    </div>
                    <div class="bg-white border border-gray-200 rounded-lg p-4 shadow-sm">
                        <p class="text-xs text-gray-600 uppercase mb-1">Rechargement POS</p>
                        <p class="text-2xl font-bold text-teal-600" id="detail-pos-rechargement">-</p>
                        <p class="text-xs text-gray-500 mt-1">FCFA</p>
                    </div>
                </div>
            </div>

            <!-- Top 50 Transactions -->
            <div class="mb-4">
                <h4 class="text-lg font-semibold text-gray-800 mb-4">Top 50 Transactions</h4>
                <div class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden">
                    <div class="overflow-x-auto max-h-96">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50 sticky top-0">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Producteur</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Délégué</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Poids (kg)</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Montant Push</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Montant Espèces</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="detail-transactions-body" class="bg-white divide-y divide-gray-200">
                                <!-- Data will be inserted here -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
let currentPeriod = 'today';
let statisticsData = null;
let cooperativeCodesFilter = null;
let sortByPush = false; // Toggle state for cooperative sorting

// Push Agri business campagne 2025 cooperative codes from backend
const pushAgriCooperatives = @json($pushAgriCooperatives);

document.addEventListener('DOMContentLoaded', function() {
    // Initialize with today's data
    loadStatistics('today');

    // Setup delegation filter change handler
    document.getElementById('delegation-filter').addEventListener('change', function() {
        // Reload statistics with current period and new delegation filter
        const startDate = document.getElementById('start-date').value;
        const endDate = document.getElementById('end-date').value;

        if (currentPeriod === 'custom' && startDate && endDate) {
            loadStatistics(currentPeriod, startDate, endDate);
        } else {
            loadStatistics(currentPeriod);
        }
    });

    // Setup Push Agri filter button
    document.getElementById('push-agri-filter-btn').addEventListener('click', function() {
        cooperativeCodesFilter = pushAgriCooperatives;
        document.getElementById('cooperative-filter').value = 'Push Agri 2025 (' + pushAgriCooperatives.length + ' coopératives)';
        document.getElementById('clear-cooperative-filter-btn').classList.remove('hidden');

        // Reload statistics with current period and cooperative filter
        const startDate = document.getElementById('start-date').value;
        const endDate = document.getElementById('end-date').value;

        if (currentPeriod === 'custom' && startDate && endDate) {
            loadStatistics(currentPeriod, startDate, endDate);
        } else {
            loadStatistics(currentPeriod);
        }
    });

    // Setup clear cooperative filter button
    document.getElementById('clear-cooperative-filter-btn').addEventListener('click', function() {
        cooperativeCodesFilter = null;
        document.getElementById('cooperative-filter').value = '';
        document.getElementById('cooperative-filter').placeholder = 'Aucun filtre appliqué';
        document.getElementById('clear-cooperative-filter-btn').classList.add('hidden');

        // Reload statistics without cooperative filter
        const startDate = document.getElementById('start-date').value;
        const endDate = document.getElementById('end-date').value;

        if (currentPeriod === 'custom' && startDate && endDate) {
            loadStatistics(currentPeriod, startDate, endDate);
        } else {
            loadStatistics(currentPeriod);
        }
    });

    // Setup tab click handlers
    document.querySelectorAll('.tab-button').forEach(button => {
        button.addEventListener('click', function() {
            const period = this.dataset.period;

            // Update active tab
            document.querySelectorAll('.tab-button').forEach(btn => {
                btn.classList.remove('border-green-600', 'text-green-600');
                btn.classList.add('border-transparent', 'text-gray-500');
            });
            this.classList.remove('border-transparent', 'text-gray-500');
            this.classList.add('border-green-600', 'text-green-600');

            // Show/hide custom date picker
            if (period === 'custom') {
                document.getElementById('custom-date-picker').classList.remove('hidden');
            } else {
                document.getElementById('custom-date-picker').classList.add('hidden');
                // Load statistics for predefined periods
                loadStatistics(period);
            }
        });
    });

    // Setup custom date apply button
    document.getElementById('apply-custom-dates').addEventListener('click', function() {
        const startDate = document.getElementById('start-date').value;
        const endDate = document.getElementById('end-date').value;

        if (!startDate || !endDate) {
            alert('Veuillez sélectionner les deux dates');
            return;
        }

        if (new Date(startDate) > new Date(endDate)) {
            alert('La date de début doit être antérieure à la date de fin');
            return;
        }

        loadStatistics('custom', startDate, endDate);
    });

    // Toggle sort cooperatives button
    document.getElementById('toggle-sort-cooperatives').addEventListener('click', function() {
        sortByPush = !sortByPush;

        // Update toggle button appearance
        const toggle = this;
        const toggleCircle = toggle.querySelector('span');

        if (sortByPush) {
            toggle.classList.remove('bg-gray-200');
            toggle.classList.add('bg-green-600');
            toggle.setAttribute('aria-checked', 'true');
            toggleCircle.classList.remove('translate-x-1');
            toggleCircle.classList.add('translate-x-6');
        } else {
            toggle.classList.remove('bg-green-600');
            toggle.classList.add('bg-gray-200');
            toggle.setAttribute('aria-checked', 'false');
            toggleCircle.classList.remove('translate-x-6');
            toggleCircle.classList.add('translate-x-1');
        }

        // Re-render the cooperatives table with current data
        if (statisticsData && statisticsData.top_cooperatives) {
            displayTopCooperatives(statisticsData.top_cooperatives);
        }
    });
});

function loadStatistics(period, startDate = null, endDate = null) {
    currentPeriod = period;

    // Show loading state
    document.getElementById('loading-state').classList.remove('hidden');
    document.getElementById('content-container').classList.add('hidden');

    // Build API URL
    let apiUrl = '/api/v1/mobile-statistics?period=' + period;
    if (period === 'custom' && startDate && endDate) {
        apiUrl += '&start_date=' + startDate + '&end_date=' + endDate;
    }

    // Add delegation filter if selected
    const delegationId = document.getElementById('delegation-filter').value;
    if (delegationId) {
        apiUrl += '&delegation_id=' + delegationId;
    }

    // Add cooperative codes filter if applied
    if (cooperativeCodesFilter && cooperativeCodesFilter.length > 0) {
        apiUrl += '&cooperative_codes=' + encodeURIComponent(JSON.stringify(cooperativeCodesFilter));
    }

    // Fetch statistics from API
    fetch(apiUrl)
        .then(response => response.json())
        .then(data => {
            if (data.status) {
                statisticsData = data.data;
                displayStatistics(data.data, data.cached_at, data.from_cache);
            } else {
                showError('Erreur lors du chargement des statistiques');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showError('Erreur de connexion au serveur');
        });
}

function displayStatistics(data, cachedAt = null, fromCache = false) {
    // Hide loading, show content
    document.getElementById('loading-state').classList.add('hidden');
    document.getElementById('content-container').classList.remove('hidden');

    // Display period
    const periodLabels = {
        'today': "Aujourd'hui",
        'yesterday': 'Hier',
        'last_week': 'Semaine Dernière',
        'last_month': 'Mois Dernier',
        'custom': 'Période Personnalisée'
    };
    document.getElementById('period-display').textContent = periodLabels[data.period] || data.period;

    // Display date range
    const startDate = new Date(data.date_range.start).toLocaleDateString('fr-FR');
    const endDate = new Date(data.date_range.end).toLocaleDateString('fr-FR');
    document.getElementById('date-range-display').textContent = `${startDate} - ${endDate}`;

    // Display comparison period
    if (data.comparison_date_range) {
        const compStartDate = new Date(data.comparison_date_range.start).toLocaleDateString('fr-FR');
        const compEndDate = new Date(data.comparison_date_range.end).toLocaleDateString('fr-FR');
        document.getElementById('comparison-period-display').textContent = `${compStartDate} - ${compEndDate}`;
    }

    // Display cache timestamp
    if (cachedAt) {
        const cacheDate = new Date(cachedAt);
        const cacheTime = cacheDate.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        const cacheText = fromCache ? `Mis en cache à ${cacheTime}` : `Généré à ${cacheTime}`;
        document.getElementById('cache-timestamp').textContent = cacheText;

        // Add visual indicator for cached data
        const cacheIndicator = document.getElementById('cache-indicator');
        if (fromCache) {
            cacheIndicator.classList.add('text-blue-600');
            cacheIndicator.classList.remove('text-gray-600');
        } else {
            cacheIndicator.classList.add('text-green-600');
            cacheIndicator.classList.remove('text-gray-600', 'text-blue-600');
        }
    }

    // Main statistics
    document.getElementById('total-purchases').textContent = formatNumber(data.purchases.total_count);
    updateTrendIndicator('total-purchases-trend', data.purchases.total_count_comparison);

    document.getElementById('cash-only-purchases').textContent = formatNumber(data.purchases.cash_only);
    document.getElementById('with-push-purchases').textContent = formatNumber(data.purchases.with_push);
    document.getElementById('unique-cooperatives').textContent = formatNumber(data.cooperatives.unique_transacted);
    updateTrendIndicator('unique-cooperatives-trend', data.cooperatives.unique_transacted_comparison);

    document.getElementById('unique-farmers').textContent = formatNumber(data.farmers.unique_transacted);
    updateTrendIndicator('unique-farmers-trend', data.farmers.unique_transacted_comparison);

    document.getElementById('pre-registered-farmers').textContent = formatNumber(data.farmers.pre_registered);
    document.getElementById('registered-farmers').textContent = formatNumber(data.farmers.registered);

    // Calculate weight in tonnes (1kg = 2800 FCFA)
    const weightInKg = data.payments.total_amount / 2800;
    const weightInTonnes = weightInKg / 1000;
    document.getElementById('total-weight').textContent = formatWeight(weightInTonnes);
    document.getElementById('total-amount').textContent = formatAmount(data.payments.total_amount) + ' FCFA';
    updateTrendIndicator('total-amount-trend', data.payments.total_amount_comparison);

    // Payment statistics
    document.getElementById('push-amount').textContent = formatAmount(data.payments.push_amount);
    updateTrendIndicator('push-amount-trend', data.payments.push_amount_comparison);

    document.getElementById('cash-amount').textContent = formatAmount(data.payments.cash_amount);
    updateTrendIndicator('cash-amount-trend', data.payments.cash_amount_comparison);

    document.getElementById('depot-vente-amount').textContent = formatAmount(data.payments.depot_vente_amount);
    updateTrendIndicator('depot-vente-amount-trend', data.payments.depot_vente_amount_comparison);

    // Calculate push percentage
    const pushPercentage = data.payments.total_amount > 0
        ? ((data.payments.push_amount / data.payments.total_amount) * 100).toFixed(1)
        : 0;
    document.getElementById('push-percentage').textContent = pushPercentage;

    // Rechargement statistics
    document.getElementById('total-rechargement').textContent = formatAmount(data.rechargements.total_amount);
    updateTrendIndicator('total-rechargement-trend', data.rechargements.total_amount_comparison);

    document.getElementById('bank-rechargement').textContent = formatAmount(data.rechargements.bank_amount);
    updateTrendIndicator('bank-rechargement-trend', data.rechargements.bank_amount_comparison);

    document.getElementById('pos-rechargement').textContent = formatAmount(data.rechargements.pos_amount);
    updateTrendIndicator('pos-rechargement-trend', data.rechargements.pos_amount_comparison);

    // Top delegations for rechargements
    displayTopPosDelegations(data.top_pos_delegations);
    displayTopBankDelegations(data.top_bank_delegations);
    displayTopTotalRechargementDelegations(data.top_total_rechargement_delegations);

    // Top cooperatives
    displayTopCooperatives(data.top_cooperatives);
}

function displayTopPosDelegations(delegations) {
    const tbody = document.getElementById('top-pos-delegations-body');

    if (!delegations || delegations.length === 0) {
        tbody.innerHTML = '<tr><td colspan="3" class="px-2 py-2 text-center text-gray-400 text-xs">Aucune donnée</td></tr>';
        return;
    }

    tbody.innerHTML = delegations.map((delegation, index) => `
        <tr class="hover:bg-gray-50">
            <td class="px-2 py-1.5 whitespace-nowrap text-xs text-gray-600">${index + 1}</td>
            <td class="px-2 py-1.5 text-xs text-gray-900">${delegation.delegation_name}</td>
            <td class="px-2 py-1.5 whitespace-nowrap text-xs text-right font-semibold text-teal-600">${formatAmount(delegation.total_amount)}</td>
        </tr>
    `).join('');
}

function displayTopBankDelegations(delegations) {
    const tbody = document.getElementById('top-bank-delegations-body');

    if (!delegations || delegations.length === 0) {
        tbody.innerHTML = '<tr><td colspan="3" class="px-2 py-2 text-center text-gray-400 text-xs">Aucune donnée</td></tr>';
        return;
    }

    tbody.innerHTML = delegations.map((delegation, index) => `
        <tr class="hover:bg-gray-50">
            <td class="px-2 py-1.5 whitespace-nowrap text-xs text-gray-600">${index + 1}</td>
            <td class="px-2 py-1.5 text-xs text-gray-900">${delegation.delegation_name}</td>
            <td class="px-2 py-1.5 whitespace-nowrap text-xs text-right font-semibold text-cyan-600">${formatAmount(delegation.total_amount)}</td>
        </tr>
    `).join('');
}

function displayTopTotalRechargementDelegations(delegations) {
    const tbody = document.getElementById('top-total-rechargement-delegations-body');

    if (!delegations || delegations.length === 0) {
        tbody.innerHTML = '<tr><td colspan="3" class="px-2 py-2 text-center text-gray-400 text-xs">Aucune donnée</td></tr>';
        return;
    }

    tbody.innerHTML = delegations.map((delegation, index) => `
        <tr class="hover:bg-gray-50">
            <td class="px-2 py-1.5 whitespace-nowrap text-xs text-gray-600">${index + 1}</td>
            <td class="px-2 py-1.5 text-xs text-gray-900">${delegation.delegation_name}</td>
            <td class="px-2 py-1.5 whitespace-nowrap text-xs text-right font-semibold text-indigo-600">${formatAmount(delegation.total_amount)}</td>
        </tr>
    `).join('');
}

function displayTopCooperatives(cooperatives) {
    const tbody = document.getElementById('top-cooperatives-body');

    if (cooperatives.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="px-6 py-4 text-center text-gray-500">Aucune donnée disponible</td></tr>';
        return;
    }

    // Sort cooperatives based on toggle state
    let sortedCooperatives = [...cooperatives];
    if (sortByPush) {
        // Sort by push_amount descending
        sortedCooperatives.sort((a, b) => (b.push_amount || 0) - (a.push_amount || 0));
    } else {
        // Sort by total_amount descending (default)
        sortedCooperatives.sort((a, b) => (b.total_amount || 0) - (a.total_amount || 0));
    }

    // Take top 10
    sortedCooperatives = sortedCooperatives.slice(0, 10);

    tbody.innerHTML = sortedCooperatives.map((coop, displayIndex) => {
        // Find original index for farmers modal
        const originalIndex = cooperatives.findIndex(c => c.cooperative_name === coop.cooperative_name);

        return `
        <tr class="hover:bg-gray-50 cursor-pointer" onclick="showCooperativeDetails(${coop.cooperative_id}, '${coop.cooperative_name.replace(/'/g, "\\'")}')">
            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">${displayIndex + 1}</td>
            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">${coop.cooperative_name}</td>
            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">${coop.delegation_regional}</td>
            <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-green-600">${formatAmount(coop.total_amount)} FCFA</td>
            <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-blue-600">${formatAmount(coop.push_amount)} FCFA</td>
            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">${formatNumber(coop.unique_farmers_count)}</td>
            <td class="px-6 py-4 whitespace-nowrap text-sm">
                <button onclick="event.stopPropagation(); showFarmers('${coop.cooperative_name}', ${originalIndex})" class="text-blue-600 hover:text-blue-800 font-medium">
                    Voir producteurs
                </button>
            </td>
        </tr>
    `}).join('');
}

function showFarmers(cooperativeName, index) {
    const farmers = statisticsData.top_cooperatives[index].farmers;

    document.getElementById('modal-title').textContent = `Producteurs - ${cooperativeName}`;

    const tbody = document.getElementById('farmers-modal-body');

    if (farmers.length === 0) {
        tbody.innerHTML = '<tr><td colspan="2" class="px-4 py-2 text-center text-gray-500">Aucun producteur</td></tr>';
    } else {
        tbody.innerHTML = farmers.map(farmer => `
            <tr>
                <td class="px-4 py-2 text-sm text-gray-900">${farmer.name}</td>
                <td class="px-4 py-2 text-sm text-gray-500">${farmer.identifier}</td>
            </tr>
        `).join('');
    }

    document.getElementById('farmers-modal').classList.remove('hidden');
}

function closeFarmersModal() {
    document.getElementById('farmers-modal').classList.add('hidden');
}

function formatAmount(amount) {
    return new Intl.NumberFormat('fr-FR', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 0
    }).format(amount || 0);
}

function formatNumber(num) {
    return new Intl.NumberFormat('fr-FR').format(num || 0);
}

function formatWeight(weight) {
    return new Intl.NumberFormat('fr-FR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    }).format(weight || 0);
}

function getTrendIndicator(comparison) {
    if (!comparison || comparison.trend === 'stable') {
        return `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600">
            <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M3 10a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1z" clip-rule="evenodd"/>
            </svg>
            0%
        </span>`;
    }

    const isPositive = comparison.trend === 'up';
    const percent = Math.abs(comparison.change_percent);

    if (isPositive) {
        return `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700 border border-emerald-200">
            <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M3.293 9.707a1 1 0 010-1.414l6-6a1 1 0 011.414 0l6 6a1 1 0 01-1.414 1.414L11 5.414V17a1 1 0 11-2 0V5.414L4.707 9.707a1 1 0 01-1.414 0z" clip-rule="evenodd"/>
            </svg>
            +${percent}%
        </span>`;
    } else {
        return `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-rose-100 text-rose-700 border border-rose-200">
            <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M16.707 10.293a1 1 0 010 1.414l-6 6a1 1 0 01-1.414 0l-6-6a1 1 0 111.414-1.414L9 14.586V3a1 1 0 012 0v11.586l4.293-4.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
            </svg>
            ${percent}%
        </span>`;
    }
}

function updateTrendIndicator(elementId, comparison) {
    const element = document.getElementById(elementId);
    if (element && comparison) {
        element.innerHTML = getTrendIndicator(comparison);
    }
}

function showError(message) {
    document.getElementById('loading-state').innerHTML = `
        <div class="text-center py-12">
            <svg class="w-16 h-16 mx-auto text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
            </svg>
            <p class="mt-4 text-red-600 font-medium">${message}</p>
            <button onclick="loadStatistics(currentPeriod)" class="mt-4 px-4 py-2 bg-green-600 text-white rounded hover:bg-green-700">
                Réessayer
            </button>
        </div>
    `;
}

// Toggle delegations table
function toggleDelegations(type) {
    const table = document.getElementById(type + '-table');
    const icon = document.getElementById(type + '-icon');

    if (table.classList.contains('hidden')) {
        table.classList.remove('hidden');
        icon.classList.remove('rotate-180');
    } else {
        table.classList.add('hidden');
        icon.classList.add('rotate-180');
    }
}

// Graphs functionality
let kpiChart = null;
let timeSeriesData = null;
let selectedStartDate = null;
let selectedEndDate = null;

document.getElementById('show-graphs-btn').addEventListener('click', function() {
    document.getElementById('graphs-modal').classList.remove('hidden');
    if (!timeSeriesData) {
        loadTimeSeriesData();
    }
});

document.getElementById('close-graphs-btn').addEventListener('click', function() {
    document.getElementById('graphs-modal').classList.add('hidden');
});

// Apply filter from graph selection
document.getElementById('apply-graph-filter-btn').addEventListener('click', function() {
    if (selectedStartDate && selectedEndDate) {
        // Close graphs modal
        document.getElementById('graphs-modal').classList.add('hidden');

        // Switch to custom tab
        document.querySelectorAll('.tab-button').forEach(btn => {
            btn.classList.remove('border-green-600', 'text-green-600');
            btn.classList.add('border-transparent', 'text-gray-500');
        });
        document.getElementById('custom-tab').classList.remove('border-transparent', 'text-gray-500');
        document.getElementById('custom-tab').classList.add('border-green-600', 'text-green-600');

        // Show custom date picker with selected dates
        document.getElementById('custom-date-picker').classList.remove('hidden');
        document.getElementById('start-date').value = selectedStartDate;
        document.getElementById('end-date').value = selectedEndDate;

        // Load statistics for the selected range
        loadStatistics('custom', selectedStartDate, selectedEndDate);
    }
});

// Reset zoom button
document.getElementById('reset-zoom-btn').addEventListener('click', function() {
    if (kpiChart) {
        kpiChart.resetZoom();
        selectedStartDate = null;
        selectedEndDate = null;
        document.getElementById('apply-graph-filter-btn').classList.add('hidden');
        document.getElementById('reset-zoom-btn').classList.add('hidden');
        document.getElementById('selected-range-display').textContent = 'Cliquez et glissez sur le graphique pour sélectionner une plage';
    }
});

// Graph tab switching
document.querySelectorAll('.graph-tab-button').forEach(button => {
    button.addEventListener('click', function() {
        const graphType = this.dataset.graph;

        // Update active tab
        document.querySelectorAll('.graph-tab-button').forEach(btn => {
            btn.classList.remove('border-indigo-600', 'text-indigo-600');
            btn.classList.add('border-transparent', 'text-gray-500');
        });
        this.classList.remove('border-transparent', 'text-gray-500');
        this.classList.add('border-indigo-600', 'text-indigo-600');

        // Render graph
        renderGraph(graphType);
    });
});

function loadTimeSeriesData() {
    // Show loading state
    document.getElementById('graph-loading').classList.remove('hidden');
    document.getElementById('graph-loading').classList.add('flex');
    document.getElementById('kpi-chart').classList.add('hidden');
    document.getElementById('graph-controls').classList.add('hidden');

    const delegationId = document.getElementById('delegation-filter').value;
    let apiUrl = '/api/v1/mobile-statistics/time-series';
    let params = [];

    if (delegationId) {
        params.push('delegation_id=' + delegationId);
    }

    // Add cooperative codes filter if applied
    if (cooperativeCodesFilter && cooperativeCodesFilter.length > 0) {
        params.push('cooperative_codes=' + encodeURIComponent(JSON.stringify(cooperativeCodesFilter)));
    }

    if (params.length > 0) {
        apiUrl += '?' + params.join('&');
    }

    fetch(apiUrl)
        .then(response => response.json())
        .then(data => {
            if (data.status) {
                timeSeriesData = data.data;

                // Hide loading, show chart and controls
                document.getElementById('graph-loading').classList.add('hidden');
                document.getElementById('graph-loading').classList.remove('flex');
                document.getElementById('kpi-chart').classList.remove('hidden');
                document.getElementById('graph-controls').classList.remove('hidden');

                renderGraph('purchases');
            }
        })
        .catch(error => {
            console.error('Error loading time series:', error);

            // Hide loading on error
            document.getElementById('graph-loading').classList.add('hidden');
            document.getElementById('graph-loading').classList.remove('flex');
        });
}

function renderGraph(graphType) {
    if (!timeSeriesData) return;

    const ctx = document.getElementById('kpi-chart').getContext('2d');

    if (kpiChart) {
        kpiChart.destroy();
    }

    const labels = timeSeriesData.map(d => {
        const date = new Date(d.date);
        return date.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit' });
    });

    let datasets = [];
    let title = '';

    switch(graphType) {
        case 'purchases':
            title = 'Évolution des Achats';
            datasets = [{
                label: "Nombre d'achats",
                data: timeSeriesData.map(d => d.purchases_count),
                borderColor: 'rgb(59, 130, 246)',
                backgroundColor: 'rgba(59, 130, 246, 0.1)',
                fill: true,
                tension: 0.4
            }];
            break;

        case 'amounts':
            title = 'Évolution des Montants';
            datasets = [
                {
                    label: 'Montant Total',
                    data: timeSeriesData.map(d => d.total_amount),
                    borderColor: 'rgb(147, 51, 234)',
                    backgroundColor: 'rgba(147, 51, 234, 0.1)',
                    fill: true,
                    tension: 0.4
                },
                {
                    label: 'Paiement Push',
                    data: timeSeriesData.map(d => d.push_amount),
                    borderColor: 'rgb(34, 197, 94)',
                    backgroundColor: 'rgba(34, 197, 94, 0.1)',
                    fill: true,
                    tension: 0.4
                },
                {
                    label: 'Paiement Espèces',
                    data: timeSeriesData.map(d => d.cash_amount),
                    borderColor: 'rgb(234, 179, 8)',
                    backgroundColor: 'rgba(234, 179, 8, 0.1)',
                    fill: true,
                    tension: 0.4
                }
            ];
            break;

        case 'farmers':
            title = 'Évolution des Producteurs Uniques';
            datasets = [{
                label: 'Producteurs uniques',
                data: timeSeriesData.map(d => d.unique_farmers),
                borderColor: 'rgb(234, 179, 8)',
                backgroundColor: 'rgba(234, 179, 8, 0.1)',
                fill: true,
                tension: 0.4
            }];
            break;

        case 'rechargements':
            title = 'Évolution des Rechargements';
            datasets = [
                {
                    label: 'Total Rechargement',
                    data: timeSeriesData.map(d => d.total_rechargement),
                    borderColor: 'rgb(99, 102, 241)',
                    backgroundColor: 'rgba(99, 102, 241, 0.1)',
                    fill: true,
                    tension: 0.4
                },
                {
                    label: 'Rechargement POS',
                    data: timeSeriesData.map(d => d.pos_rechargement),
                    borderColor: 'rgb(20, 184, 166)',
                    backgroundColor: 'rgba(20, 184, 166, 0.1)',
                    fill: true,
                    tension: 0.4
                },
                {
                    label: 'Rechargement Banque',
                    data: timeSeriesData.map(d => d.bank_rechargement),
                    borderColor: 'rgb(6, 182, 212)',
                    backgroundColor: 'rgba(6, 182, 212, 0.1)',
                    fill: true,
                    tension: 0.4
                }
            ];
            break;
    }

    kpiChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: datasets
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: true,
                    position: 'top',
                },
                title: {
                    display: true,
                    text: title,
                    font: {
                        size: 16,
                        weight: 'bold'
                    }
                },
                tooltip: {
                    mode: 'index',
                    intersect: false,
                },
                zoom: {
                    pan: {
                        enabled: true,
                        mode: 'x',
                    },
                    zoom: {
                        drag: {
                            enabled: true,
                            backgroundColor: 'rgba(59, 130, 246, 0.2)',
                            borderColor: 'rgb(59, 130, 246)',
                            borderWidth: 1,
                        },
                        mode: 'x',
                        onZoomComplete: function({chart}) {
                            // Get the visible range after zoom
                            const xScale = chart.scales.x;
                            const startIndex = Math.floor(xScale.min);
                            const endIndex = Math.ceil(xScale.max);

                            if (startIndex >= 0 && endIndex < timeSeriesData.length) {
                                const startDate = timeSeriesData[startIndex].date;
                                const endDate = timeSeriesData[endIndex].date;

                                selectedStartDate = startDate;
                                selectedEndDate = endDate;

                                // Format dates for display
                                const startFormatted = new Date(startDate).toLocaleDateString('fr-FR', {
                                    day: '2-digit',
                                    month: 'long',
                                    year: 'numeric'
                                });
                                const endFormatted = new Date(endDate).toLocaleDateString('fr-FR', {
                                    day: '2-digit',
                                    month: 'long',
                                    year: 'numeric'
                                });

                                document.getElementById('selected-range-display').textContent =
                                    `${startFormatted} - ${endFormatted}`;
                                document.getElementById('apply-graph-filter-btn').classList.remove('hidden');
                                document.getElementById('reset-zoom-btn').classList.remove('hidden');
                            }
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            if (graphType === 'amounts' || graphType === 'rechargements') {
                                return new Intl.NumberFormat('fr-FR').format(value) + ' FCFA';
                            }
                            return value;
                        }
                    }
                },
                x: {
                    grid: {
                        display: false
                    }
                }
            }
        }
    });
}

// Close modal when clicking outside
document.getElementById('farmers-modal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeFarmersModal();
    }
});

// Cooperative Details Modal Functions
function showCooperativeDetails(cooperativeId, cooperativeName) {
    // Show modal and loading state
    document.getElementById('cooperative-details-modal').classList.remove('hidden');
    document.getElementById('cooperative-details-loading').classList.remove('hidden');
    document.getElementById('cooperative-details-content').classList.add('hidden');

    // Set title
    document.getElementById('cooperative-detail-title').textContent = cooperativeName;

    // Get date range from current statistics data
    let startDate, endDate;
    if (statisticsData && statisticsData.date_range) {
        startDate = statisticsData.date_range.start;
        endDate = statisticsData.date_range.end;
    } else {
        // Fallback to today
        const today = new Date();
        startDate = today.toISOString().split('T')[0];
        endDate = startDate;
    }

    // Update period display
    const start = new Date(startDate).toLocaleDateString('fr-FR');
    const end = new Date(endDate).toLocaleDateString('fr-FR');
    document.getElementById('cooperative-detail-period').textContent = `Période: ${start} - ${end}`;

    // Fetch cooperative details
    const apiUrl = `/api/v1/mobile-statistics/cooperative-details?cooperative_id=${cooperativeId}&start_date=${startDate}&end_date=${endDate}`;

    fetch(apiUrl)
        .then(response => response.json())
        .then(data => {
            if (data.status) {
                displayCooperativeDetails(data.data);
            } else {
                alert('Erreur lors du chargement des détails');
                closeCooperativeDetailsModal();
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Erreur de connexion au serveur');
            closeCooperativeDetailsModal();
        });
}

function displayCooperativeDetails(data) {
    // Hide loading, show content
    document.getElementById('cooperative-details-loading').classList.add('hidden');
    document.getElementById('cooperative-details-content').classList.remove('hidden');

    // First Row: Purchases, Farmers, Weight/Value
    document.getElementById('detail-total-purchases').textContent = formatNumber(data.purchases.total);
    document.getElementById('detail-cash-only-purchases').textContent = formatNumber(data.purchases.cash_only);
    document.getElementById('detail-with-push-purchases').textContent = formatNumber(data.purchases.with_push);

    document.getElementById('detail-unique-farmers').textContent = formatNumber(data.farmers.unique_count);
    document.getElementById('detail-with-card-ccc').textContent = formatNumber(data.farmers.with_card_ccc);
    document.getElementById('detail-pre-registered').textContent = formatNumber(data.farmers.pre_registered);

    document.getElementById('detail-total-weight').textContent = formatWeight(data.weight_and_value.total_weight_tonnes);
    document.getElementById('detail-equivalent-value').textContent = formatAmount(data.weight_and_value.equivalent_value) + ' FCFA';

    // Second Row: Payment Statistics
    document.getElementById('detail-push-amount').textContent = formatAmount(data.payments.push_amount);
    document.getElementById('detail-cash-amount').textContent = formatAmount(data.payments.cash_amount);
    document.getElementById('detail-depot-vente-amount').textContent = formatAmount(data.payments.depot_vente_amount);
    document.getElementById('detail-push-percentage').textContent = data.payments.push_percentage.toFixed(1);

    // Third Row: Rechargements
    document.getElementById('detail-bank-rechargement').textContent = formatAmount(data.rechargements.bank_amount);
    document.getElementById('detail-pos-rechargement').textContent = formatAmount(data.rechargements.pos_amount);

    // Top 50 Transactions
    const tbody = document.getElementById('detail-transactions-body');

    if (!data.top_transactions || data.top_transactions.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="px-4 py-4 text-center text-gray-500">Aucune transaction</td></tr>';
        return;
    }

    tbody.innerHTML = data.top_transactions.map(transaction => {
        const date = new Date(transaction.purchase_date);
        const formattedDate = date.toLocaleDateString('fr-FR', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });

        return `
            <tr class="hover:bg-gray-50">
                <td class="px-4 py-3 text-sm text-gray-900">
                    <div>${transaction.farmer_name}</div>
                    <div class="text-xs text-gray-500">${transaction.farmer_identifier || '-'}</div>
                </td>
                <td class="px-4 py-3 text-sm text-gray-700">${transaction.delegate_name || '-'}</td>
                <td class="px-4 py-3 text-sm font-semibold text-gray-900">${formatNumber(transaction.total_weight)}</td>
                <td class="px-4 py-3 text-sm font-semibold text-green-600">${formatAmount(transaction.amount_push)}</td>
                <td class="px-4 py-3 text-sm font-semibold text-yellow-600">${formatAmount(transaction.cash_amount)}</td>
                <td class="px-4 py-3 text-sm text-gray-500">${formattedDate}</td>
                <td class="px-4 py-3 text-sm">
                    <a href="/admin/resources/purchases/${transaction.purchase_id}"
                       target="_blank"
                       class="text-blue-600 hover:text-blue-800 font-medium">
                        Voir détails
                    </a>
                </td>
            </tr>
        `;
    }).join('');
}

function closeCooperativeDetailsModal() {
    document.getElementById('cooperative-details-modal').classList.add('hidden');
}

// Close cooperative details modal when clicking outside
document.getElementById('cooperative-details-modal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeCooperativeDetailsModal();
    }
});
</script>

@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-zoom@2.0.1/dist/chartjs-plugin-zoom.min.js"></script>
@endpush
