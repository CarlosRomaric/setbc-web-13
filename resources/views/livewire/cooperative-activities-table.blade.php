<div>
    {{-- Filters Section --}}
    <div class="bg-gray-50 border border-gray-200 rounded-lg mb-4">
        <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 rounded-t-lg">
            <div class="flex justify-between items-center">
                <h5 class="text-lg font-semibold"><i class="fas fa-filter"></i> Filters</h5>
                <button wire:click="resetFilters" class="bg-gray-500 hover:bg-gray-600 text-white px-3 py-1 rounded text-sm">
                    <i class="fas fa-redo"></i> Reset Filters
                </button>
            </div>
        </div>
        <div class="p-4">
            <div class="grid grid-cols-1 md:grid-cols-6 gap-4">
                {{-- Activity Type --}}
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Activity Type</label>
                    <select wire:model="activityType" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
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

                {{-- Status --}}
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                    <select wire:model="status" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                        <option value="">All Status</option>
                        <option value="success">Success</option>
                        <option value="failed">Failed</option>
                        <option value="pending">Pending</option>
                    </select>
                </div>

                {{-- User --}}
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">User</label>
                    <select wire:model="userId" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                        <option value="">All Users</option>
                        @foreach($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Date From --}}
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Date From</label>
                    <input type="date" wire:model="dateFrom" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                </div>

                {{-- Date To --}}
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Date To</label>
                    <input type="date" wire:model="dateTo" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                </div>

                {{-- Path --}}
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Path/Route</label>
                    <input type="text" wire:model.debounce.500ms="path" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm" placeholder="e.g., /api/v1/purchase">
                </div>

                {{-- Method --}}
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">HTTP Method</label>
                    <select wire:model="method" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                        <option value="">All Methods</option>
                        <option value="GET">GET</option>
                        <option value="POST">POST</option>
                        <option value="PUT">PUT</option>
                        <option value="DELETE">DELETE</option>
                    </select>
                </div>

                {{-- Sealed Number --}}
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Sealed Number</label>
                    <input type="text" wire:model.debounce.500ms="sealedNumber" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                </div>

                {{-- Farmer ID --}}
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Farmer ID</label>
                    <input type="text" wire:model.debounce.500ms="farmerId" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm">
                </div>

                {{-- Response Message --}}
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Response Message</label>
                    <input type="text" wire:model.debounce.500ms="responseMessage" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm" placeholder="Search in response...">
                </div>
            </div>
        </div>
    </div>

    {{-- Export Section --}}
    <div class="bg-white border border-gray-200 rounded-lg mb-4">
        <div class="p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-lg"><strong>{{ $activities->total() }}</strong> activities found</p>
                </div>
                <div>
                    <button onclick="exportActivities()" class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded text-sm">
                        <i class="fas fa-download"></i> Export to JSON
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Activities Table --}}
    <div class="bg-white border border-gray-200 rounded-lg">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-16">ID</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Activity Type</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">User</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-24">Status</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-48">Date/Time</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-20">Actions</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($activities as $activity)
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{{ $activity->id }}</td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">
                                    {{ $activity->activity_type }}
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($activity->user)
                                    <div>
                                        <div class="text-sm font-medium text-gray-900">{{ $activity->user->name }}</div>
                                        <div class="text-sm text-gray-500">{{ $activity->user->email }}</div>
                                    </div>
                                @else
                                    <span class="text-sm text-gray-500">N/A</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($activity->status === 'success')
                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">Success</span>
                                @elseif($activity->status === 'failed')
                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">Failed</span>
                                @else
                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800">Pending</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                {{ $activity->created_at->format('d/m/Y H:i:s') }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                <button class="text-blue-600 hover:text-blue-800 bg-blue-50 hover:bg-blue-100 px-3 py-1 rounded"
                                        onclick="showActivityDetails({{ $activity->id }})"
                                        title="View Details">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-8 text-center text-gray-500">
                                No activities found
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($activities->hasPages())
            <div class="bg-gray-50 px-6 py-3 border-t border-gray-200">
                {{ $activities->links() }}
            </div>
        @endif
    </div>
</div>

@push('scripts')
<script>
function exportActivities() {
    if (!confirm('Export filtered activities as JSON file?')) {
        return;
    }

    const filters = {
        activity_type: @json($this->activityType),
        status: @json($this->status),
        departement: @json($this->departement),
        date_from: @json($this->dateFrom),
        date_to: @json($this->dateTo),
        path: @json($this->path),
        sealed_number: @json($this->sealedNumber),
        method: @json($this->method),
        farmer_id: @json($this->farmerId),
        user_id: @json($this->userId),
        device_serial: @json($this->deviceSerial),
        response_message: @json($this->responseMessage)
    };

    // Show loading indicator
    const exportBtn = document.querySelector('button[onclick="exportActivities()"]');
    const originalText = exportBtn.innerHTML;
    exportBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Exporting...';
    exportBtn.disabled = true;

    // Build query parameters
    const params = new URLSearchParams();
    Object.keys(filters).forEach(key => {
        if (filters[key]) {
            params.append(key, filters[key]);
        }
    });
    params.append('include_relations', 'basic');

    fetch(`/admin/cooperative/{{ $agribusinessId }}/monitoring-activities/export?${params.toString()}`, {
        method: 'GET',
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(async response => {
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }

        // Get filename from Content-Disposition header or use default
        const contentDisposition = response.headers.get('Content-Disposition');
        let filename = 'activities_export.json';
        if (contentDisposition && contentDisposition.includes('filename=')) {
            const filenameMatch = contentDisposition.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/);
            if (filenameMatch && filenameMatch[1]) {
                filename = filenameMatch[1].replace(/['"]/g, '');
            }
        }

        // Get the response as blob for better memory handling
        const blob = await response.blob();

        // Create download link
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();

        // Cleanup
        setTimeout(() => {
            window.URL.revokeObjectURL(url);
            document.body.removeChild(a);
        }, 100);

        alert('Export completed! File downloaded successfully.');
    })
    .catch(error => {
        console.error('Export error:', error);
        alert('Export failed: ' + error.message);
    })
    .finally(() => {
        // Restore button
        exportBtn.innerHTML = originalText;
        exportBtn.disabled = false;
    });
}

function showActivityDetails(activityId) {
    // Redirect to Nova detail page
    window.location.href = '/admin/resources/monitoring-activities/' + activityId;
}
</script>
@endpush
