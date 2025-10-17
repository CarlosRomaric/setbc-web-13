@extends('backend.layouts.app')
@section('section-title') <b class="uppercase">Sealed Activities - {{ $sealed->code }}</b> @endsection

@section('content')

<div class="bg-white shadow-md rounded-lg p-6">
    <div class="mb-6">
        <h2 class="text-2xl font-bold text-gray-800">Monitoring Activities for Sealed: {{ $sealed->code }}</h2>
        <p class="text-gray-600 mt-2">All activities where this sealed code appears in the activity input</p>
        <div class="mt-4 p-4 bg-blue-50 border border-blue-200 rounded">
            <p class="text-sm text-gray-700">
                <strong>Sealed ID:</strong> {{ $sealed->id }}<br>
                <strong>Code:</strong> {{ $sealed->code }}<br>
                <strong>Status:</strong> {{ $sealed->statut ?? 'N/A' }}<br>
                <strong>Created:</strong> {{ $sealed->created_at ?? 'N/A' }}
            </p>
        </div>
    </div>

    <!-- Summary Card -->
    <div class="mb-6">
        <div class="bg-gradient-to-br from-blue-500 to-blue-600 shadow rounded-lg p-6 text-white">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm uppercase opacity-90">Total Activities Found</p>
                    <h3 class="text-3xl font-bold mt-2" id="total-activities">-</h3>
                </div>
                <div class="text-blue-200">
                    <svg class="w-12 h-12" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/>
                    </svg>
                </div>
            </div>
        </div>
    </div>

    <!-- Activity Table -->
    <div class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 bg-gray-50">
            <h3 class="text-lg font-semibold text-gray-800">Activity Log</h3>
        </div>

        <!-- Loading State -->
        <div id="loading-state" class="text-center py-12">
            <svg class="animate-spin h-12 w-12 mx-auto text-blue-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            <p class="mt-4 text-gray-600">Loading activities...</p>
        </div>

        <!-- No Data State -->
        <div id="no-data-state" class="hidden text-center py-12">
            <svg class="h-16 w-16 mx-auto text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"/>
            </svg>
            <p class="mt-4 text-gray-600 font-medium">No activities found for this sealed code</p>
        </div>

        <!-- Table Content -->
        <div id="table-content" class="hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ID</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Activity Type</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">User</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Agribusiness</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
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
                        Showing <span id="showing-from">0</span> to <span id="showing-to">0</span> of <span id="total-records">0</span> records
                    </div>
                    <div class="flex gap-2">
                        <button id="first-page" class="px-3 py-1 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed">
                            First
                        </button>
                        <button id="prev-page" class="px-3 py-1 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed">
                            Previous
                        </button>
                        <span class="px-3 py-1 text-sm font-medium text-gray-700">
                            Page <span id="current-page">1</span> of <span id="last-page">1</span>
                        </span>
                        <button id="next-page" class="px-3 py-1 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed">
                            Next
                        </button>
                        <button id="last-page-btn" class="px-3 py-1 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed">
                            Last
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Activity Detail Modal -->
<div id="activity-modal" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-11/12 max-w-4xl shadow-lg rounded-md bg-white">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-900">Activity Details</h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
        <div id="modal-content" class="mt-4">
            <!-- Content will be inserted here -->
        </div>
    </div>
</div>

<script>
let currentPage = 1;
let lastPage = 1;
const sealedId = '{{ $sealed->id }}';

document.addEventListener('DOMContentLoaded', function() {
    loadActivities(1);

    document.getElementById('first-page').addEventListener('click', () => loadActivities(1));
    document.getElementById('prev-page').addEventListener('click', () => loadActivities(currentPage - 1));
    document.getElementById('next-page').addEventListener('click', () => loadActivities(currentPage + 1));
    document.getElementById('last-page-btn').addEventListener('click', () => loadActivities(lastPage));
});

function loadActivities(page) {
    if (page < 1 || (lastPage > 0 && page > lastPage)) return;

    // Show loading state
    document.getElementById('loading-state').classList.remove('hidden');
    document.getElementById('table-content').classList.add('hidden');
    document.getElementById('no-data-state').classList.add('hidden');

    fetch(`/sealed/${sealedId}/activities?page=${page}`)
        .then(response => response.json())
        .then(data => {
            currentPage = data.pagination.current_page;
            lastPage = data.pagination.last_page;

            // Update summary
            document.getElementById('total-activities').textContent = data.pagination.total;

            if (data.data.length === 0) {
                document.getElementById('loading-state').classList.add('hidden');
                document.getElementById('no-data-state').classList.remove('hidden');
                return;
            }

            // Populate table
            const tbody = document.getElementById('activity-table-body');
            tbody.innerHTML = data.data.map((activity, index) => `
                <tr class="hover:bg-gray-50" data-activity-index="${index}">
                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                        <a href="/admin/resources/monitoring-activities/${activity.id}" target="_blank" class="text-blue-600 hover:text-blue-800">
                            #${activity.id}
                        </a>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">${escapeHtml(activity.activity_type)}</td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full ${getStatusColor(activity.status)}">
                            ${activity.status}
                        </span>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">${escapeHtml(activity.user)}</td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">${escapeHtml(activity.agribusiness)}</td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">${escapeHtml(activity.departement || 'N/A')}</td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">${activity.created_at}</td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm">
                        <button onclick="showActivityDetail(${index})" class="text-blue-600 hover:text-blue-800 font-medium">
                            View Details
                        </button>
                    </td>
                </tr>
            `).join('');

            // Store the activities data globally for access by showActivityDetail
            window.currentActivities = data.data;

            // Update pagination
            document.getElementById('showing-from').textContent = data.pagination.from || 0;
            document.getElementById('showing-to').textContent = data.pagination.to || 0;
            document.getElementById('total-records').textContent = data.pagination.total;
            document.getElementById('current-page').textContent = currentPage;
            document.getElementById('last-page').textContent = lastPage;

            // Update button states
            document.getElementById('first-page').disabled = currentPage === 1;
            document.getElementById('prev-page').disabled = currentPage === 1;
            document.getElementById('next-page').disabled = currentPage === lastPage;
            document.getElementById('last-page-btn').disabled = currentPage === lastPage;

            // Show table
            document.getElementById('loading-state').classList.add('hidden');
            document.getElementById('table-content').classList.remove('hidden');
        })
        .catch(error => {
            console.error('Error loading activities:', error);
            document.getElementById('loading-state').classList.add('hidden');
            alert('Error loading activities. Please try again.');
        });
}

function showActivityDetail(index) {
    const activity = window.currentActivities[index];
    if (!activity) {
        alert('Activity not found');
        return;
    }

    const modalContent = document.getElementById('modal-content');

    modalContent.innerHTML = `
        <div class="space-y-4">
            <div>
                <h4 class="font-semibold text-gray-700">Activity ID:</h4>
                <p class="text-gray-600">
                    <a href="/admin/resources/monitoring-activities/${activity.id}" target="_blank" class="text-blue-600 hover:text-blue-800 font-medium underline">
                        #${activity.id}
                    </a>
                </p>
            </div>
            <div>
                <h4 class="font-semibold text-gray-700">Activity Type:</h4>
                <p class="text-gray-600">${escapeHtml(activity.activity_type)}</p>
            </div>
            <div>
                <h4 class="font-semibold text-gray-700">Status:</h4>
                <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full ${getStatusColor(activity.status)}">
                    ${activity.status}
                </span>
            </div>
            <div>
                <h4 class="font-semibold text-gray-700">User:</h4>
                <p class="text-gray-600">${escapeHtml(activity.user)}</p>
            </div>
            <div>
                <h4 class="font-semibold text-gray-700">IP Address:</h4>
                <p class="text-gray-600">${escapeHtml(activity.ip_address || 'N/A')}</p>
            </div>
            <div>
                <h4 class="font-semibold text-gray-700">Activity Input:</h4>
                <pre class="bg-gray-100 p-4 rounded text-xs overflow-auto max-h-64">${JSON.stringify(activity.activity_input, null, 2)}</pre>
            </div>
            <div>
                <h4 class="font-semibold text-gray-700">Activity Output:</h4>
                <pre class="bg-gray-100 p-4 rounded text-xs overflow-auto max-h-64">${JSON.stringify(activity.activity_output, null, 2)}</pre>
            </div>
            <div class="flex justify-end gap-2 mt-4">
                <a href="/admin/resources/monitoring-activities/${activity.id}" target="_blank" class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700">
                    Open in Nova
                </a>
                <button onclick="closeModal()" class="px-4 py-2 bg-gray-300 text-gray-700 rounded hover:bg-gray-400">
                    Close
                </button>
            </div>
        </div>
    `;

    document.getElementById('activity-modal').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('activity-modal').classList.add('hidden');
}

function getStatusColor(status) {
    const colors = {
        'success': 'bg-green-100 text-green-800',
        'failed': 'bg-red-100 text-red-800',
        'pending': 'bg-yellow-100 text-yellow-800'
    };
    return colors[status] || 'bg-gray-100 text-gray-800';
}

function escapeHtml(text) {
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return String(text).replace(/[&<>"']/g, m => map[m]);
}

// Close modal when clicking outside
document.getElementById('activity-modal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeModal();
    }
});
</script>

@endsection
