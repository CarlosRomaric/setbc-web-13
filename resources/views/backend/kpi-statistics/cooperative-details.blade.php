@extends('backend.layouts.app')
@section('section-title') <b class="uppercase">{{ $cooperative->name }} - Détails Statistiques</b> @endsection

@section('content')

<div class="bg-white shadow-md rounded-lg p-6">
    <!-- Back Button and Period Info -->
    <div class="mb-6 flex items-center justify-between">
        <a href="{{ route('backend.kpi.statistics') }}" class="inline-flex items-center px-4 py-2 bg-gray-600 text-white rounded-md hover:bg-gray-700">
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
            </svg>
            Retour aux statistiques
        </a>
        <div class="text-right">
            <h3 class="text-lg font-semibold text-gray-900">{{ $cooperative->name }}</h3>
            <p class="text-sm text-gray-500" id="period-display">Chargement...</p>
        </div>
    </div>

    <!-- Date Range Picker -->
    <div class="mb-6 p-4 bg-gray-50 rounded-lg border border-gray-200">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
            <div>
                <label for="detail-start-date" class="block text-sm font-medium text-gray-700 mb-2">Date de début</label>
                <input type="date" id="detail-start-date" class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-green-500 focus:border-green-500">
            </div>
            <div>
                <label for="detail-end-date" class="block text-sm font-medium text-gray-700 mb-2">Date de fin</label>
                <input type="date" id="detail-end-date" class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-green-500 focus:border-green-500">
            </div>
            <div>
                <button id="apply-detail-dates" class="w-full px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2">
                    Appliquer
                </button>
            </div>
        </div>
    </div>

    <!-- Loading State -->
    <div id="loading-state" class="text-center py-12">
        <svg class="animate-spin h-12 w-12 mx-auto text-blue-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        <p class="mt-4 text-gray-600">Chargement des détails...</p>
    </div>

    <!-- Content -->
    <div id="content-container" class="hidden">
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

        <!-- Third Row: Balance Statistics -->
        <div class="mb-6">
            <h4 class="text-lg font-semibold text-gray-800 mb-4">Soldes Actuels</h4>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="bg-white border border-gray-200 rounded-lg p-4 shadow-sm">
                    <p class="text-xs text-gray-600 uppercase mb-1">Solde Actuel de la Coopérative</p>
                    <p class="text-2xl font-bold text-indigo-600" id="detail-cooperative-balance">
                        <span class="inline-block animate-pulse">Chargement...</span>
                    </p>
                </div>
                <div class="bg-white border border-gray-200 rounded-lg p-4 shadow-sm">
                    <p class="text-xs text-gray-600 uppercase mb-1">Solde Total des Délégués</p>
                    <p class="text-2xl font-bold text-violet-600" id="detail-delegates-balance">
                        <span class="inline-block animate-pulse">Chargement...</span>
                    </p>
                    <p class="text-xs text-gray-500 mt-1">FCFA</p>
                </div>
            </div>
        </div>

        <!-- Fourth Row: Rechargement Statistics -->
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

        <!-- Daily Purchases Chart -->
        <div class="mb-6">
            <div class="bg-white border border-gray-200 rounded-lg shadow-sm p-6">
                <h4 class="text-lg font-semibold text-gray-800 mb-4">Évolution des Achats par Jour</h4>
                <div class="relative" style="height: 400px;">
                    <canvas id="dailyPurchasesChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Top 10 Farmers -->
        <div class="mb-6">
            <h4 class="text-lg font-semibold text-gray-800 mb-4">Top 10 Producteurs</h4>
            <div class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">#</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nom Producteur</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Identifiant</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nb Achats</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Montant Total</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Montant Push</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Montant Espèces</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Dépôt Vente</th>
                            </tr>
                        </thead>
                        <tbody id="detail-top-farmers-body" class="bg-white divide-y divide-gray-200">
                            <!-- Data will be inserted here -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Top 50 Transactions -->
        <div class="mb-4">
            <h4 class="text-lg font-semibold text-gray-800 mb-4">Top 50 Transactions</h4>
            <div class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Producteur</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Délégué</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Poids (kg)</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Montant Push</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Montant Espèces</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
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

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<script>
// Get period from URL parameters or use 'today' as default
const urlParams = new URLSearchParams(window.location.search);
const period = urlParams.get('period') || 'today';
const customStartDate = urlParams.get('start_date');
const customEndDate = urlParams.get('end_date');
const cooperativeId = '{{ $cooperative->id }}';

// Load data on page load
document.addEventListener('DOMContentLoaded', function() {
    // Initialize date inputs with URL params if available
    if (customStartDate && customEndDate) {
        document.getElementById('detail-start-date').value = customStartDate;
        document.getElementById('detail-end-date').value = customEndDate;
    }

    loadCooperativeDetails();

    // Setup apply button for custom date range
    document.getElementById('apply-detail-dates').addEventListener('click', function() {
        const startDate = document.getElementById('detail-start-date').value;
        const endDate = document.getElementById('detail-end-date').value;

        if (!startDate || !endDate) {
            alert('Veuillez sélectionner les deux dates');
            return;
        }

        if (new Date(startDate) > new Date(endDate)) {
            alert('La date de début doit être antérieure à la date de fin');
            return;
        }

        loadCooperativeDetails(startDate, endDate);
    });
});

function loadCooperativeDetails(customStart = null, customEnd = null) {
    // Show loading state
    document.getElementById('loading-state').classList.remove('hidden');
    document.getElementById('content-container').classList.add('hidden');

    // Determine date range based on period or custom dates
    let startDate, endDate;

    if (customStart && customEnd) {
        startDate = customStart;
        endDate = customEnd;
    } else if (period === 'custom' && customStartDate && customEndDate) {
        startDate = customStartDate;
        endDate = customEndDate;
    } else {
        const dateRange = getDateRange(period);
        startDate = dateRange.start;
        endDate = dateRange.end;
    }

    // Update period display
    const start = new Date(startDate).toLocaleDateString('fr-FR');
    const end = new Date(endDate).toLocaleDateString('fr-FR');
    document.getElementById('period-display').textContent = `Période: ${start} - ${end}`;

    // Update date inputs
    document.getElementById('detail-start-date').value = startDate;
    document.getElementById('detail-end-date').value = endDate;

    // Fetch cooperative details
    const apiUrl = `/api/v1/mobile-statistics/cooperative-details?cooperative_id=${cooperativeId}&start_date=${startDate}&end_date=${endDate}`;

    fetch(apiUrl)
        .then(response => response.json())
        .then(data => {
            if (data.status) {
                displayCooperativeDetails(data.data);
                loadCooperativeBalances();
            } else {
                alert('Erreur lors du chargement des détails');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Erreur de connexion au serveur');
        });
}

function loadCooperativeBalances() {
    // Fetch balance data
    fetch(`/kpi-statistics/cooperative-balances/${cooperativeId}`)
        .then(response => response.json())
        .then(data => {
            if (data.status) {
                // Display cooperative balance
                const coopBalance = data.data.cooperative_balance;
                document.getElementById('detail-cooperative-balance').textContent = coopBalance;

                // Display delegates balance
                const delegatesBalance = formatAmount(data.data.delegates_balance);
                document.getElementById('detail-delegates-balance').textContent = delegatesBalance + ' FCFA';
            } else {
                document.getElementById('detail-cooperative-balance').textContent = 'Indisponible';
                document.getElementById('detail-delegates-balance').textContent = 'Indisponible';
            }
        })
        .catch(error => {
            console.error('Error loading balances:', error);
            document.getElementById('detail-cooperative-balance').textContent = 'Erreur';
            document.getElementById('detail-delegates-balance').textContent = 'Erreur';
        });
}

function formatAmount(amount) {
    return new Intl.NumberFormat('fr-FR', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 0
    }).format(amount);
}

function getDateRange(period) {
    const today = new Date();
    let start, end;

    switch(period) {
        case 'yesterday':
            start = new Date(today);
            start.setDate(today.getDate() - 1);
            end = new Date(start);
            break;
        case 'last_week':
            end = new Date(today);
            end.setDate(today.getDate() - 1);
            start = new Date(end);
            start.setDate(end.getDate() - 6);
            break;
        case 'last_month':
            end = new Date(today);
            end.setDate(today.getDate() - 1);
            start = new Date(end);
            start.setDate(end.getDate() - 29);
            break;
        case 'campaign_start':
            start = new Date(2025, 9, 1); // October 1, 2025 (month is 0-indexed)
            end = new Date(today);
            break;
        case 'mid_campaign':
            start = new Date(2026, 2, 1); // March 1, 2026 (month is 0-indexed)
            end = new Date(today);
            break;
        case 'today':
        default:
            start = new Date(today);
            end = new Date(today);
            break;
    }

    return {
        start: start.toISOString().split('T')[0],
        end: end.toISOString().split('T')[0]
    };
}

function displayCooperativeDetails(data) {
    // Hide loading, show content
    document.getElementById('loading-state').classList.add('hidden');
    document.getElementById('content-container').classList.remove('hidden');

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

    // Top 10 Farmers
    const farmersBody = document.getElementById('detail-top-farmers-body');

    if (!data.top_farmers || data.top_farmers.length === 0) {
        farmersBody.innerHTML = '<tr><td colspan="8" class="px-6 py-4 text-center text-gray-500">Aucun producteur</td></tr>';
    } else {
        farmersBody.innerHTML = data.top_farmers.map((farmer, index) => {
            return `
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 text-sm font-medium text-gray-900">${index + 1}</td>
                    <td class="px-6 py-4 text-sm text-gray-900">
                        <a href="/admin/resources/farmers/${farmer.farmer_id}" target="_blank" class="text-blue-600 hover:text-blue-800 font-medium hover:underline">
                            ${farmer.farmer_name}
                        </a>
                    </td>
                    <td class="px-6 py-4 text-sm text-gray-600">${farmer.identifier || '-'}</td>
                    <td class="px-6 py-4 text-sm text-gray-900">${formatNumber(farmer.purchase_count)}</td>
                    <td class="px-6 py-4 text-sm font-semibold text-blue-600">${formatAmount(farmer.total_amount)} FCFA</td>
                    <td class="px-6 py-4 text-sm font-semibold text-green-600">${formatAmount(farmer.total_push)} FCFA</td>
                    <td class="px-6 py-4 text-sm font-semibold text-yellow-600">${formatAmount(farmer.total_cash)} FCFA</td>
                    <td class="px-6 py-4 text-sm font-semibold text-purple-600">${formatAmount(farmer.total_depot_vente)} FCFA</td>
                </tr>
            `;
        }).join('');
    }

    // Top 50 Transactions
    const tbody = document.getElementById('detail-transactions-body');

    if (!data.top_transactions || data.top_transactions.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="px-6 py-4 text-center text-gray-500">Aucune transaction</td></tr>';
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
                <td class="px-6 py-4 text-sm text-gray-900">
                    <div>${transaction.farmer_name}</div>
                    <div class="text-xs text-gray-500">${transaction.farmer_identifier || '-'}</div>
                </td>
                <td class="px-6 py-4 text-sm text-gray-700">${transaction.delegate_name || '-'}</td>
                <td class="px-6 py-4 text-sm font-semibold text-gray-900">${formatNumber(transaction.total_weight)}</td>
                <td class="px-6 py-4 text-sm font-semibold text-green-600">${formatAmount(transaction.amount_push)}</td>
                <td class="px-6 py-4 text-sm font-semibold text-yellow-600">${formatAmount(transaction.cash_amount)}</td>
                <td class="px-6 py-4 text-sm text-gray-500">${formattedDate}</td>
                <td class="px-6 py-4 text-sm">
                    <a href="/admin/resources/purchases/${transaction.purchase_id}"
                       target="_blank"
                       class="text-blue-600 hover:text-blue-800 font-medium">
                        Voir détails
                    </a>
                </td>
            </tr>
        `;
    }).join('');

    // Create Daily Purchases Chart
    createDailyPurchasesChart(data.daily_purchases);
}

let dailyPurchasesChart = null;

function createDailyPurchasesChart(dailyData) {
    const ctx = document.getElementById('dailyPurchasesChart');

    // Destroy existing chart if it exists
    if (dailyPurchasesChart) {
        dailyPurchasesChart.destroy();
    }

    // Prepare data
    const labels = dailyData.map(item => {
        const date = new Date(item.date);
        return date.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit' });
    });
    const counts = dailyData.map(item => item.count);

    // Create chart
    dailyPurchasesChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Nombre d\'achats',
                data: counts,
                borderColor: 'rgb(59, 130, 246)',
                backgroundColor: 'rgba(59, 130, 246, 0.1)',
                borderWidth: 2,
                fill: true,
                tension: 0.4,
                pointRadius: 4,
                pointHoverRadius: 6,
                pointBackgroundColor: 'rgb(59, 130, 246)',
                pointBorderColor: '#fff',
                pointBorderWidth: 2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: true,
                    position: 'top',
                },
                tooltip: {
                    mode: 'index',
                    intersect: false,
                    callbacks: {
                        label: function(context) {
                            return context.dataset.label + ': ' + context.parsed.y + ' achats';
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1,
                        callback: function(value) {
                            return value;
                        }
                    },
                    title: {
                        display: true,
                        text: 'Nombre d\'achats'
                    }
                },
                x: {
                    title: {
                        display: true,
                        text: 'Date'
                    }
                }
            }
        }
    });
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
</script>

@endsection
