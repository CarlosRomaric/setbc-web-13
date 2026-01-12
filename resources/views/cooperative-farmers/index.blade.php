@extends('backend.layouts.app')

@section('content')
<div class="py-5">
    <div class="mb-4">
        <div class="flex justify-between items-center">
            <div>
                <h2 class="text-2xl font-bold mb-1">Producteurs avec Achats</h2>
                <p class="text-gray-600 mb-0">
                    Coopérative: <strong>{{ $agribusiness->name }}</strong> ({{ $agribusiness->reference }})
                </p>
            </div>
            <div>
                <a href="/admin/resources/agribusinesses/{{ $agribusiness->id }}" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded">
                    <i class="fas fa-arrow-left"></i> Retour à la Coopérative
                </a>
            </div>
        </div>
    </div>

    <!-- Filters Section -->
    <div class="bg-gray-50 border border-gray-200 rounded-lg mb-4">
        <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 rounded-t-lg">
            <div class="flex justify-between items-center">
                <h5 class="text-lg font-semibold"><i class="fas fa-filter"></i> Filtres</h5>
                <button onclick="resetFilters()" class="bg-gray-500 hover:bg-gray-600 text-white px-3 py-1 rounded text-sm">
                    <i class="fas fa-redo"></i> Réinitialiser
                </button>
            </div>
        </div>
        <div class="p-4">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <!-- Search -->
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Recherche</label>
                    <input type="text" id="search" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm" placeholder="Identifiant, nom, téléphone, CNI...">
                </div>

                <!-- Date From -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Date début</label>
                    <input type="date" id="dateFrom" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                </div>

                <!-- Date To -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Date fin</label>
                    <input type="date" id="dateTo" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                </div>
            </div>
        </div>
    </div>

    <!-- Results Section -->
    <div class="bg-white border border-gray-200 rounded-lg">
        <div class="px-4 py-3 border-b border-gray-200 flex justify-between items-center">
            <div>
                <span id="resultCount" class="font-semibold">Chargement...</span>
            </div>
            <div>
                <button onclick="exportFarmers()" class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded text-sm">
                    <i class="fas fa-download"></i> Exporter en CSV
                </button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th scope="col" class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer" onclick="sortBy('identifier')">
                            Identifiant <i id="sort-identifier" class="fas fa-sort ml-1"></i>
                        </th>
                        <th scope="col" class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer" onclick="sortBy('lastname')">
                            Nom <i id="sort-lastname" class="fas fa-sort ml-1"></i>
                        </th>
                        <th scope="col" class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer" onclick="sortBy('firstname')">
                            Prénom <i id="sort-firstname" class="fas fa-sort ml-1"></i>
                        </th>
                        <th scope="col" class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer" onclick="sortBy('phone')">
                            Téléphone <i id="sort-phone" class="fas fa-sort ml-1"></i>
                        </th>
                        <th scope="col" class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer" onclick="sortBy('purchase_count')">
                            Achats <i id="sort-purchase_count" class="fas fa-sort ml-1"></i>
                        </th>
                        <th scope="col" class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer" onclick="sortBy('total_amount')">
                            Montant Total <i id="sort-total_amount" class="fas fa-sort-down ml-1"></i>
                        </th>
                        <th scope="col" class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer" onclick="sortBy('first_purchase_date')">
                            Premier Achat <i id="sort-first_purchase_date" class="fas fa-sort ml-1"></i>
                        </th>
                        <th scope="col" class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer" onclick="sortBy('last_purchase_date')">
                            Dernier Achat <i id="sort-last_purchase_date" class="fas fa-sort ml-1"></i>
                        </th>
                        <th scope="col" class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Actions
                        </th>
                    </tr>
                </thead>
                <tbody id="farmersTableBody" class="bg-white divide-y divide-gray-200">
                    <tr>
                        <td colspan="9" class="px-4 py-8 text-center text-gray-500">
                            <i class="fas fa-spinner fa-spin text-3xl"></i>
                            <p class="mt-2">Chargement des producteurs...</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div id="paginationContainer" class="px-4 py-3 border-t border-gray-200"></div>
    </div>
</div>
@endsection

@push('scripts')
<script>
const AGRIBUSINESS_ID = '{{ $agribusiness->id }}';
let currentPage = 1;
let currentSortBy = 'total_amount';
let currentSortDir = 'desc';
let debounceTimer = null;

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    loadFarmers();

    // Add event listeners to filters
    const filterInputs = ['search', 'dateFrom', 'dateTo'];

    filterInputs.forEach(id => {
        const element = document.getElementById(id);
        if (element) {
            element.addEventListener('change', function() {
                currentPage = 1;
                loadFarmers();
            });

            // For text inputs, use debounce
            if (element.type === 'text') {
                element.addEventListener('input', function() {
                    clearTimeout(debounceTimer);
                    debounceTimer = setTimeout(() => {
                        currentPage = 1;
                        loadFarmers();
                    }, 500);
                });
            }
        }
    });
});

function getFilters() {
    return {
        search: document.getElementById('search').value,
        date_from: document.getElementById('dateFrom').value,
        date_to: document.getElementById('dateTo').value,
        sort_by: currentSortBy,
        sort_dir: currentSortDir,
        page: currentPage
    };
}

function sortBy(column) {
    if (currentSortBy === column) {
        currentSortDir = currentSortDir === 'asc' ? 'desc' : 'asc';
    } else {
        currentSortBy = column;
        currentSortDir = 'desc';
    }

    // Update sort icons
    document.querySelectorAll('[id^="sort-"]').forEach(icon => {
        icon.className = 'fas fa-sort ml-1';
    });
    const currentIcon = document.getElementById('sort-' + column);
    if (currentIcon) {
        currentIcon.className = 'fas fa-sort-' + (currentSortDir === 'asc' ? 'up' : 'down') + ' ml-1';
    }

    currentPage = 1;
    loadFarmers();
}

function loadFarmers() {
    const filters = getFilters();
    const queryString = new URLSearchParams(filters).toString();

    document.getElementById('farmersTableBody').innerHTML = `
        <tr>
            <td colspan="9" class="px-4 py-8 text-center text-gray-500">
                <i class="fas fa-spinner fa-spin text-3xl"></i>
                <p class="mt-2">Chargement des producteurs...</p>
            </td>
        </tr>
    `;

    fetch('/cooperative/' + AGRIBUSINESS_ID + '/farmers/data?' + queryString)
        .then(response => response.json())
        .then(data => {
            displayFarmers(data);
        })
        .catch(error => {
            console.error('Error loading farmers:', error);
            document.getElementById('farmersTableBody').innerHTML = `
                <tr>
                    <td colspan="9" class="px-4 py-8 text-center text-red-600">
                        <i class="fas fa-exclamation-triangle text-3xl"></i>
                        <p class="mt-2">Erreur lors du chargement: ${error.message}</p>
                    </td>
                </tr>
            `;
        });
}

function displayFarmers(data) {
    const tbody = document.getElementById('farmersTableBody');
    const countElement = document.getElementById('resultCount');

    countElement.textContent = data.total + ' producteurs trouvés';

    if (data.data.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="9" class="px-4 py-8 text-center text-gray-500">
                    <i class="fas fa-inbox text-3xl"></i>
                    <p class="mt-2">Aucun producteur trouvé</p>
                </td>
            </tr>
        `;
        return;
    }

    let html = '';

    data.data.forEach(farmer => {
        const totalAmount = farmer.total_amount ? Number(farmer.total_amount).toLocaleString('fr-FR') : '0';
        const firstDate = farmer.first_purchase_date ? new Date(farmer.first_purchase_date).toLocaleDateString('fr-FR') : '-';
        const lastDate = farmer.last_purchase_date ? new Date(farmer.last_purchase_date).toLocaleDateString('fr-FR') : '-';

        html += `
            <tr class="hover:bg-gray-50">
                <td class="px-4 py-3 whitespace-nowrap text-sm font-medium text-gray-900">${farmer.identifier || '-'}</td>
                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">${farmer.lastname || '-'}</td>
                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">${farmer.firstname || '-'}</td>
                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500">${farmer.phone || '-'}</td>
                <td class="px-4 py-3 whitespace-nowrap text-sm text-right text-gray-900">${farmer.purchase_count}</td>
                <td class="px-4 py-3 whitespace-nowrap text-sm text-right font-semibold text-green-600">${totalAmount} XOF</td>
                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500">${firstDate}</td>
                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500">${lastDate}</td>
                <td class="px-4 py-3 whitespace-nowrap text-center text-sm">
                    <a href="/admin/resources/farmers/${farmer.id}" target="_blank" class="text-blue-600 hover:text-blue-800" title="Voir dans Nova">
                        <i class="fas fa-external-link-alt"></i>
                    </a>
                </td>
            </tr>
        `;
    });

    tbody.innerHTML = html;

    // Display pagination
    displayPagination(data);
}

function displayPagination(data) {
    const container = document.getElementById('paginationContainer');

    if (data.last_page <= 1) {
        container.innerHTML = '';
        return;
    }

    let html = '<div class="flex justify-between items-center">';
    html += '<div class="text-sm text-gray-600">Page ' + data.current_page + ' sur ' + data.last_page + ' (' + data.total + ' résultats)</div>';
    html += '<div class="space-x-2">';

    if (data.current_page > 1) {
        html += '<button onclick="changePage(' + (data.current_page - 1) + ')" class="px-3 py-1 bg-gray-200 rounded hover:bg-gray-300">Précédent</button>';
    }

    if (data.current_page < data.last_page) {
        html += '<button onclick="changePage(' + (data.current_page + 1) + ')" class="px-3 py-1 bg-gray-200 rounded hover:bg-gray-300">Suivant</button>';
    }

    html += '</div></div>';
    container.innerHTML = html;
}

function changePage(page) {
    currentPage = page;
    loadFarmers();
    window.scrollTo(0, 0);
}

function resetFilters() {
    document.getElementById('search').value = '';
    document.getElementById('dateFrom').value = '';
    document.getElementById('dateTo').value = '';

    currentPage = 1;
    currentSortBy = 'total_amount';
    currentSortDir = 'desc';

    // Reset sort icons
    document.querySelectorAll('[id^="sort-"]').forEach(icon => {
        icon.className = 'fas fa-sort ml-1';
    });
    document.getElementById('sort-total_amount').className = 'fas fa-sort-down ml-1';

    loadFarmers();
}

function exportFarmers() {
    const filters = getFilters();
    delete filters.page;
    delete filters.sort_by;
    delete filters.sort_dir;

    const queryString = new URLSearchParams(filters).toString();
    window.location.href = '/cooperative/' + AGRIBUSINESS_ID + '/farmers/export?' + queryString;
}
</script>
@endpush
