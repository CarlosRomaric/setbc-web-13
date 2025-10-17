@extends('backend.layouts.app')
@section('section-title') <b class="uppercase">SETBC POS Alert Activity</b> @endsection

@section('content')

<div class="bg-white shadow-md rounded-lg p-6">
    <div class="mb-6">
        <h2 class="text-2xl font-bold text-gray-800">SETBC POS Alert Activity</h2>
        <p class="text-gray-600 mt-2">Surveillance des activités et alertes des terminaux POS</p>
    </div>

    <!-- Filters Section -->
    <div class="mb-6 p-4 bg-gray-50 rounded-lg border border-gray-200">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
                <label for="date-filter" class="block text-sm font-medium text-gray-700 mb-2">Date</label>
                <input type="date" id="date-filter" class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-green-500 focus:border-green-500">
            </div>
            <div>
                <label for="status-filter" class="block text-sm font-medium text-gray-700 mb-2">Statut</label>
                <select id="status-filter" class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-green-500 focus:border-green-500">
                    <option value="">Tous les statuts</option>
                    <option value="active">Actif</option>
                    <option value="inactive">Inactif</option>
                    <option value="alert">Alerte</option>
                </select>
            </div>
            <div>
                <label for="pos-filter" class="block text-sm font-medium text-gray-700 mb-2">Terminal POS</label>
                <select id="pos-filter" class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-green-500 focus:border-green-500">
                    <option value="">Tous les terminaux</option>
                </select>
            </div>
            <div class="flex items-end">
                <button id="apply-filters" class="w-full px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2">
                    Appliquer
                </button>
            </div>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-gradient-to-br from-green-500 to-green-600 shadow rounded-lg p-6 text-white">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm uppercase opacity-90">POS Actifs</p>
                    <h3 class="text-3xl font-bold mt-2" id="active-pos-count">-</h3>
                </div>
                <div class="text-green-200">
                    <svg class="w-12 h-12" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-gradient-to-br from-yellow-500 to-yellow-600 shadow rounded-lg p-6 text-white">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm uppercase opacity-90">POS Inactifs</p>
                    <h3 class="text-3xl font-bold mt-2" id="inactive-pos-count">-</h3>
                </div>
                <div class="text-yellow-200">
                    <svg class="w-12 h-12" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-gradient-to-br from-red-500 to-red-600 shadow rounded-lg p-6 text-white">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm uppercase opacity-90">Alertes</p>
                    <h3 class="text-3xl font-bold mt-2" id="alert-count">-</h3>
                </div>
                <div class="text-red-200">
                    <svg class="w-12 h-12" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-gradient-to-br from-blue-500 to-blue-600 shadow rounded-lg p-6 text-white">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm uppercase opacity-90">Total Transactions</p>
                    <h3 class="text-3xl font-bold mt-2" id="total-transactions">-</h3>
                </div>
                <div class="text-blue-200">
                    <svg class="w-12 h-12" fill="currentColor" viewBox="0 0 20 20">
                        <path d="M4 4a2 2 0 00-2 2v4a2 2 0 002 2V6h10a2 2 0 00-2-2H4zm2 6a2 2 0 012-2h8a2 2 0 012 2v4a2 2 0 01-2 2H8a2 2 0 01-2-2v-4zm6 4a2 2 0 100-4 2 2 0 000 4z"/>
                    </svg>
                </div>
            </div>
        </div>
    </div>

    <!-- Activity Table -->
    <div class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 bg-gray-50">
            <h3 class="text-lg font-semibold text-gray-800">Activités des Terminaux POS</h3>
        </div>

        <!-- Loading State -->
        <div id="loading-state" class="text-center py-12">
            <svg class="animate-spin h-12 w-12 mx-auto text-green-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            <p class="mt-4 text-gray-600">Chargement des données...</p>
        </div>

        <!-- Table Content -->
        <div id="table-content" class="hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Terminal POS</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Coopérative</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Statut</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Dernière Activité</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Transactions</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Montant Total</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Alertes</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="activity-table-body" class="bg-white divide-y divide-gray-200">
                        <!-- Data will be inserted here -->
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div class="px-6 py-4 border-t border-gray-200 bg-gray-50">
                <div class="flex items-center justify-between">
                    <div class="text-sm text-gray-600">
                        Affichage de <span id="showing-from">1</span> à <span id="showing-to">10</span> sur <span id="total-records">0</span> enregistrements
                    </div>
                    <div class="flex gap-2">
                        <button id="prev-page" class="px-3 py-1 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed">
                            Précédent
                        </button>
                        <button id="next-page" class="px-3 py-1 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed">
                            Suivant
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Initialize with today's data
    loadPosActivity();

    // Apply filters button
    document.getElementById('apply-filters').addEventListener('click', function() {
        loadPosActivity();
    });
});

function loadPosActivity() {
    // Show loading state
    document.getElementById('loading-state').classList.remove('hidden');
    document.getElementById('table-content').classList.add('hidden');

    // TODO: Implement API call to fetch POS activity data
    // For now, showing sample data after a delay
    setTimeout(function() {
        // Sample data
        displaySampleData();

        // Hide loading, show content
        document.getElementById('loading-state').classList.add('hidden');
        document.getElementById('table-content').classList.remove('hidden');
    }, 1000);
}

function displaySampleData() {
    // Update summary cards
    document.getElementById('active-pos-count').textContent = '45';
    document.getElementById('inactive-pos-count').textContent = '5';
    document.getElementById('alert-count').textContent = '3';
    document.getElementById('total-transactions').textContent = '1,234';

    // Sample table data
    const tbody = document.getElementById('activity-table-body');
    tbody.innerHTML = `
        <tr class="hover:bg-gray-50">
            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">POS-001</td>
            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">COOP ABC</td>
            <td class="px-6 py-4 whitespace-nowrap">
                <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full bg-green-100 text-green-800">
                    Actif
                </span>
            </td>
            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">Il y a 5 min</td>
            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">23</td>
            <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-gray-900">1,234,500 FCFA</td>
            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">0</td>
            <td class="px-6 py-4 whitespace-nowrap text-sm">
                <button class="text-blue-600 hover:text-blue-800 font-medium">Détails</button>
            </td>
        </tr>
        <tr class="hover:bg-gray-50">
            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">POS-002</td>
            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">COOP XYZ</td>
            <td class="px-6 py-4 whitespace-nowrap">
                <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full bg-red-100 text-red-800">
                    Alerte
                </span>
            </td>
            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">Il y a 2 heures</td>
            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">15</td>
            <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-gray-900">890,000 FCFA</td>
            <td class="px-6 py-4 whitespace-nowrap">
                <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full bg-red-100 text-red-800">
                    2
                </span>
            </td>
            <td class="px-6 py-4 whitespace-nowrap text-sm">
                <button class="text-blue-600 hover:text-blue-800 font-medium">Détails</button>
            </td>
        </tr>
    `;

    // Update pagination
    document.getElementById('showing-from').textContent = '1';
    document.getElementById('showing-to').textContent = '2';
    document.getElementById('total-records').textContent = '2';
}

function formatAmount(amount) {
    return new Intl.NumberFormat('fr-FR', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 0
    }).format(amount || 0);
}
</script>

@endsection
