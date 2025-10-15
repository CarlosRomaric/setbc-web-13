@extends('backend.layouts.app')

@section('content')
<div class="py-5">
    <div class="mb-4">
        <div class="flex justify-between items-center">
            <div>
                <h2 class="text-2xl font-bold mb-1">Monitoring Activities</h2>
                <p class="text-gray-600 mb-0">
                    Cooperative: <strong>{{ $agribusiness->name }}</strong> ({{ $agribusiness->reference }})
                </p>
            </div>
            <div>
                <a href="/admin/resources/agribusinesses/{{ $agribusiness->id }}" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded">
                    <i class="fas fa-arrow-left"></i> Back to Cooperative
                </a>
            </div>
        </div>
    </div>

    <!-- Filters Section -->
    <div class="bg-gray-50 border border-gray-200 rounded-lg mb-4">
        <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 rounded-t-lg">
            <div class="flex justify-between items-center">
                <h5 class="text-lg font-semibold"><i class="fas fa-filter"></i> Filters</h5>
                <button onclick="resetFilters()" class="bg-gray-500 hover:bg-gray-600 text-white px-3 py-1 rounded text-sm">
                    <i class="fas fa-redo"></i> Reset Filters
                </button>
            </div>
        </div>
        <div class="p-4">
            <div class="grid grid-cols-1 md:grid-cols-6 gap-4">
                <!-- Activity Type -->
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Activity Type</label>
                    <select id="activityType" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                        <option value="">All Types</option>
                        <option value="DELEGUE_LOGIN">Connexion Délégué</option>
                        <option value="BO_LOGIN">Connexion BO</option>
                        <option value="SYSTEM_PING">Ping Système</option>
                        <option value="SYNC_FARMERS">Sync Producteurs</option>
                        <option value="SYNC_PAYMENTS">Sync Paiements</option>
                        <option value="SYNC_SEALEDS">Sync Scellés</option>
                        <option value="PURCHASE_ONLINE">Achat Online</option>
                        <option value="PURCHASE_OFFLINE">Achat Offline</option>
                        <option value="PURCHASE_SMS">Achat SMS</option>
                        <option value="GENERIC_API_REQUEST">API Request</option>
                        <option value="GENERIC_WEB_REQUEST">Web Request</option>
                    </select>
                </div>

                <!-- Status -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                    <select id="status" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                        <option value="">All Status</option>
                        <option value="success">Success</option>
                        <option value="failed">Failed</option>
                        <option value="pending">Pending</option>
                    </select>
                </div>

                <!-- User -->
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">User</label>
                    <select id="userId" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                        <option value="">All Users</option>
                        @foreach($users as $user)
                            <option value="{{ $user->id }}">{{ $user->firstname }} {{ $user->lastname }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Date From -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Date From</label>
                    <input type="date" id="dateFrom" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                </div>

                <!-- Date To -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Date To</label>
                    <input type="date" id="dateTo" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                </div>

                <!-- Path -->
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Path/Route</label>
                    <input type="text" id="path" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm" placeholder="e.g., /api/v1/purchase">
                </div>

                <!-- Method -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">HTTP Method</label>
                    <select id="method" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                        <option value="">All Methods</option>
                        <option value="GET">GET</option>
                        <option value="POST">POST</option>
                        <option value="PUT">PUT</option>
                        <option value="DELETE">DELETE</option>
                    </select>
                </div>

                <!-- Sealed Number -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Sealed Number</label>
                    <input type="text" id="sealedNumber" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                </div>

                <!-- Farmer ID -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Farmer ID</label>
                    <input type="text" id="farmerId" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                </div>

                <!-- Response Message -->
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Response Message</label>
                    <input type="text" id="responseMessage" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm" placeholder="Search in response...">
                </div>
            </div>

            <!-- Advanced JSON Search -->
            <div class="mt-4 pt-4 border-t border-gray-200">
                <h6 class="text-sm font-semibold text-gray-700 mb-3">
                    <i class="fas fa-code"></i> Advanced JSON Search
                    <span class="text-xs font-normal text-gray-500 ml-2">(Search any key in activity_input or activity_output)</span>
                </h6>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <!-- Search in Activity Input -->
                    <div class="bg-blue-50 p-3 rounded border border-blue-200">
                        <label class="block text-sm font-medium text-blue-900 mb-2">
                            <i class="fas fa-arrow-right"></i> Search in Activity Input
                        </label>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <input type="text" id="jsonInputKey" class="w-full px-3 py-2 border border-blue-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm" placeholder="JSON Key (e.g., parameters.user_id)">
                                <p class="text-xs text-gray-600 mt-1">Examples: method, parameters.farmer_id, route</p>
                            </div>
                            <div>
                                <input type="text" id="jsonInputValue" class="w-full px-3 py-2 border border-blue-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm" placeholder="Value to search">
                            </div>
                        </div>
                    </div>

                    <!-- Search in Activity Output -->
                    <div class="bg-green-50 p-3 rounded border border-green-200">
                        <label class="block text-sm font-medium text-green-900 mb-2">
                            <i class="fas fa-arrow-left"></i> Search in Activity Output
                        </label>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <input type="text" id="jsonOutputKey" class="w-full px-3 py-2 border border-green-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500 text-sm" placeholder="JSON Key (e.g., error.code)">
                                <p class="text-xs text-gray-600 mt-1">Examples: message, status_code, error.message</p>
                            </div>
                            <div>
                                <input type="text" id="jsonOutputValue" class="w-full px-3 py-2 border border-green-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500 text-sm" placeholder="Value to search">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Results Section -->
    <div class="bg-white border border-gray-200 rounded-lg">
        <div class="px-4 py-3 border-b border-gray-200 flex justify-between items-center">
            <div>
                <span id="resultCount" class="font-semibold">Loading...</span>
            </div>
            <div>
                <button onclick="exportActivities()" class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded text-sm">
                    <i class="fas fa-download"></i> Export to JSON
                </button>
            </div>
        </div>

        <div id="activitiesContainer" class="p-4">
            <div class="text-center py-8">
                <i class="fas fa-spinner fa-spin text-3xl text-gray-400"></i>
                <p class="text-gray-500 mt-2">Loading activities...</p>
            </div>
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
let debounceTimer = null;

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    loadActivities();

    // Add event listeners to filters
    const filterInputs = [
        'activityType', 'status', 'userId', 'dateFrom', 'dateTo',
        'path', 'method', 'sealedNumber', 'farmerId', 'responseMessage',
        'jsonInputKey', 'jsonInputValue', 'jsonOutputKey', 'jsonOutputValue'
    ];

    filterInputs.forEach(id => {
        const element = document.getElementById(id);
        if (element) {
            element.addEventListener('change', function() {
                currentPage = 1;
                loadActivities();
            });

            // For text inputs, use debounce
            if (element.type === 'text' || element.type === 'date') {
                element.addEventListener('input', function() {
                    clearTimeout(debounceTimer);
                    debounceTimer = setTimeout(() => {
                        currentPage = 1;
                        loadActivities();
                    }, 500);
                });
            }
        }
    });

    // Load URL parameters if any
    const params = new URLSearchParams(window.location.search);
    params.forEach((value, key) => {
        const element = document.getElementById(key);
        if (element) {
            element.value = value;
        }
    });
});

function getFilters() {
    return {
        activity_type: document.getElementById('activityType').value,
        status: document.getElementById('status').value,
        user_id: document.getElementById('userId').value,
        date_from: document.getElementById('dateFrom').value,
        date_to: document.getElementById('dateTo').value,
        path: document.getElementById('path').value,
        method: document.getElementById('method').value,
        sealed_number: document.getElementById('sealedNumber').value,
        farmer_id: document.getElementById('farmerId').value,
        response_message: document.getElementById('responseMessage').value,
        json_input_key: document.getElementById('jsonInputKey').value,
        json_input_value: document.getElementById('jsonInputValue').value,
        json_output_key: document.getElementById('jsonOutputKey').value,
        json_output_value: document.getElementById('jsonOutputValue').value,
        page: currentPage
    };
}

function loadActivities() {
    const filters = getFilters();
    const queryString = new URLSearchParams(filters).toString();

    document.getElementById('activitiesContainer').innerHTML = `
        <div class="text-center py-8">
            <i class="fas fa-spinner fa-spin text-3xl text-gray-400"></i>
            <p class="text-gray-500 mt-2">Loading activities...</p>
        </div>
    `;

    fetch('/cooperative/' + AGRIBUSINESS_ID + '/monitoring-activities/data?' + queryString)
        .then(response => response.json())
        .then(data => {
            displayActivities(data);
        })
        .catch(error => {
            console.error('Error loading activities:', error);
            document.getElementById('activitiesContainer').innerHTML = `
                <div class="text-center py-8 text-red-600">
                    <i class="fas fa-exclamation-triangle text-3xl"></i>
                    <p class="mt-2">Error loading activities: ' + error.message + '</p>
                </div>
            `;
        });
}

function displayActivities(data) {
    const container = document.getElementById('activitiesContainer');
    const countElement = document.getElementById('resultCount');

    countElement.textContent = data.total + ' activities found';

    if (data.data.length === 0) {
        container.innerHTML = `
            <div class="text-center py-8 text-gray-500">
                <i class="fas fa-inbox text-3xl"></i>
                <p class="mt-2">No activities found</p>
            </div>
        `;
        return;
    }

    let html = '<div class="space-y-3">';

    data.data.forEach(activity => {
        const statusColor = activity.status === 'success' ? 'green' : activity.status === 'failed' ? 'red' : 'yellow';
        const user = activity.user ? activity.user.firstname + ' ' + activity.user.lastname : 'Unknown';

        html += `
            <div class="border border-gray-200 rounded-lg p-4 hover:shadow-md transition">
                <div class="flex justify-between items-start mb-2">
                    <div class="flex-1">
                        <span class="inline-block px-2 py-1 text-xs font-semibold rounded bg-blue-100 text-blue-800">
                            ` + activity.activity_type + `
                        </span>
                        <span class="inline-block px-2 py-1 text-xs font-semibold rounded bg-` + statusColor + `-100 text-` + statusColor + `-800 ml-2">
                            ` + activity.status + `
                        </span>
                    </div>
                    <div class="flex items-center gap-3">
                        <a href="/admin/resources/monitoring-activities/` + activity.id + `"
                           target="_blank"
                           class="text-blue-600 hover:text-blue-800"
                           title="View in Nova">
                            <i class="fas fa-external-link-alt"></i>
                        </a>
                        <div class="text-sm text-gray-500">
                            ` + new Date(activity.created_at).toLocaleString() + `
                        </div>
                    </div>
                </div>
                <div class="text-sm text-gray-600">
                    <strong>User:</strong> ` + user + `
                </div>
                <div class="mt-2 grid grid-cols-2 gap-2 text-xs">
                    <div class="bg-blue-50 p-2 rounded">
                        <strong>Input:</strong>
                        <pre class="mt-1 overflow-auto max-h-20">` + JSON.stringify(activity.activity_input, null, 2) + `</pre>
                    </div>
                    <div class="bg-green-50 p-2 rounded">
                        <strong>Output:</strong>
                        <pre class="mt-1 overflow-auto max-h-20">` + JSON.stringify(activity.activity_output, null, 2) + `</pre>
                    </div>
                </div>
            </div>
        `;
    });

    html += '</div>';
    container.innerHTML = html;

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
    html += '<div class="text-sm text-gray-600">Page ' + data.current_page + ' of ' + data.last_page + '</div>';
    html += '<div class="space-x-2">';

    if (data.current_page > 1) {
        html += '<button onclick="changePage(' + (data.current_page - 1) + ')" class="px-3 py-1 bg-gray-200 rounded hover:bg-gray-300">Previous</button>';
    }

    if (data.current_page < data.last_page) {
        html += '<button onclick="changePage(' + (data.current_page + 1) + ')" class="px-3 py-1 bg-gray-200 rounded hover:bg-gray-300">Next</button>';
    }

    html += '</div></div>';
    container.innerHTML = html;
}

function changePage(page) {
    currentPage = page;
    loadActivities();
    window.scrollTo(0, 0);
}

function resetFilters() {
    document.getElementById('activityType').value = '';
    document.getElementById('status').value = '';
    document.getElementById('userId').value = '';
    document.getElementById('dateFrom').value = '';
    document.getElementById('dateTo').value = '';
    document.getElementById('path').value = '';
    document.getElementById('method').value = '';
    document.getElementById('sealedNumber').value = '';
    document.getElementById('farmerId').value = '';
    document.getElementById('responseMessage').value = '';
    document.getElementById('jsonInputKey').value = '';
    document.getElementById('jsonInputValue').value = '';
    document.getElementById('jsonOutputKey').value = '';
    document.getElementById('jsonOutputValue').value = '';

    currentPage = 1;
    loadActivities();
}

function exportActivities() {
    const userEmail = '{{ auth()->user()->email ?? "" }}';
    const email = prompt('Entrez l\'adresse email pour recevoir le fichier d\'export:', userEmail);

    if (!email) {
        return;
    }

    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailRegex.test(email)) {
        alert('Adresse email invalide. Veuillez réessayer.');
        return;
    }

    const filters = getFilters();
    delete filters.page; // Don't include page in export

    const exportBtn = event.target;
    const originalText = exportBtn.innerHTML;
    exportBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> En cours...';
    exportBtn.disabled = true;

    const formData = new FormData();
    formData.append('email', email);

    Object.keys(filters).forEach(key => {
        if (filters[key] !== null && filters[key] !== undefined && filters[key] !== '') {
            formData.append(key, filters[key]);
        }
    });

    const csrfToken = document.querySelector('meta[name="csrf_token"]')?.getAttribute('content') ||
                      document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    fetch('/cooperative/' + AGRIBUSINESS_ID + '/monitoring-activities/export', {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken
        },
        body: formData
    })
    .then(async response => {
        const data = await response.json();

        if (!response.ok) {
            throw new Error(data.message || 'HTTP error! status: ' + response.status);
        }

        return data;
    })
    .then(data => {
        alert(data.message || 'Export lancé avec succès! Vous recevrez un email une fois terminé.');
    })
    .catch(error => {
        console.error('Export error:', error);
        alert('Échec de l\'export: ' + error.message);
    })
    .finally(() => {
        exportBtn.innerHTML = originalText;
        exportBtn.disabled = false;
    });
}
</script>
@endpush
