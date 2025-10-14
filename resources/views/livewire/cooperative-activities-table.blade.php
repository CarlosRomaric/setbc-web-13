<div>
    {{-- Filters Section --}}
    <div class="card mb-4 filter-card">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-filter"></i> Filters</h5>
                <button wire:click="resetFilters" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-redo"></i> Reset Filters
                </button>
            </div>
        </div>
        <div class="card-body">
            <div class="row g-3">
                {{-- Activity Type --}}
                <div class="col-md-3">
                    <label class="form-label">Activity Type</label>
                    <select wire:model="activityType" class="form-select form-select-sm">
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
                <div class="col-md-2">
                    <label class="form-label">Status</label>
                    <select wire:model="status" class="form-select form-select-sm">
                        <option value="">All Status</option>
                        <option value="success">Success</option>
                        <option value="failed">Failed</option>
                        <option value="pending">Pending</option>
                    </select>
                </div>

                {{-- User --}}
                <div class="col-md-3">
                    <label class="form-label">User</label>
                    <select wire:model="userId" class="form-select form-select-sm">
                        <option value="">All Users</option>
                        @foreach($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Date From --}}
                <div class="col-md-2">
                    <label class="form-label">Date From</label>
                    <input type="date" wire:model="dateFrom" class="form-control form-control-sm">
                </div>

                {{-- Date To --}}
                <div class="col-md-2">
                    <label class="form-label">Date To</label>
                    <input type="date" wire:model="dateTo" class="form-control form-control-sm">
                </div>

                {{-- Path --}}
                <div class="col-md-3">
                    <label class="form-label">Path/Route</label>
                    <input type="text" wire:model.debounce.500ms="path" class="form-control form-control-sm" placeholder="e.g., /api/v1/purchase">
                </div>

                {{-- Method --}}
                <div class="col-md-2">
                    <label class="form-label">HTTP Method</label>
                    <select wire:model="method" class="form-select form-select-sm">
                        <option value="">All Methods</option>
                        <option value="GET">GET</option>
                        <option value="POST">POST</option>
                        <option value="PUT">PUT</option>
                        <option value="DELETE">DELETE</option>
                    </select>
                </div>

                {{-- Sealed Number --}}
                <div class="col-md-2">
                    <label class="form-label">Sealed Number</label>
                    <input type="text" wire:model.debounce.500ms="sealedNumber" class="form-control form-control-sm">
                </div>

                {{-- Farmer ID --}}
                <div class="col-md-2">
                    <label class="form-label">Farmer ID</label>
                    <input type="text" wire:model.debounce.500ms="farmerId" class="form-control form-control-sm">
                </div>

                {{-- Response Message --}}
                <div class="col-md-3">
                    <label class="form-label">Response Message</label>
                    <input type="text" wire:model.debounce.500ms="responseMessage" class="form-control form-control-sm" placeholder="Search in response...">
                </div>
            </div>
        </div>
    </div>

    {{-- Export Section --}}
    <div class="card mb-4">
        <div class="card-body">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <p class="mb-0"><strong>{{ $activities->total() }}</strong> activities found</p>
                </div>
                <div class="col-md-4 text-end">
                    <button onclick="exportActivities()" class="btn btn-primary btn-sm">
                        <i class="fas fa-download"></i> Export to JSON
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Activities Table --}}
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 50px;">ID</th>
                            <th>Activity Type</th>
                            <th>User</th>
                            <th style="width: 100px;">Status</th>
                            <th style="width: 200px;">Date/Time</th>
                            <th style="width: 80px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($activities as $activity)
                            <tr class="activity-row">
                                <td>{{ $activity->id }}</td>
                                <td>
                                    <span class="badge bg-info activity-badge">
                                        {{ $activity->activity_type }}
                                    </span>
                                </td>
                                <td>
                                    @if($activity->user)
                                        <div>
                                            <strong>{{ $activity->user->name }}</strong><br>
                                            <small class="text-muted">{{ $activity->user->email }}</small>
                                        </div>
                                    @else
                                        <span class="text-muted">N/A</span>
                                    @endif
                                </td>
                                <td>
                                    @if($activity->status === 'success')
                                        <span class="badge bg-success">Success</span>
                                    @elseif($activity->status === 'failed')
                                        <span class="badge bg-danger">Failed</span>
                                    @else
                                        <span class="badge bg-warning">Pending</span>
                                    @endif
                                </td>
                                <td>
                                    <small>{{ $activity->created_at->format('d/m/Y H:i:s') }}</small>
                                </td>
                                <td>
                                    <button class="btn btn-sm btn-outline-primary"
                                            onclick="showActivityDetails({{ $activity->id }})"
                                            title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">
                                    No activities found
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($activities->hasPages())
            <div class="card-footer">
                {{ $activities->links() }}
            </div>
        @endif
    </div>
</div>

@push('scripts')
<script>
function exportActivities() {
    if (!confirm('Export all filtered activities? You will receive an email when the export is complete.')) {
        return;
    }

    const filters = {
        activity_type: @json($activityType),
        status: @json($status),
        departement: @json($departement),
        date_from: @json($dateFrom),
        date_to: @json($dateTo),
        path: @json($path),
        sealed_number: @json($sealedNumber),
        method: @json($method),
        farmer_id: @json($farmerId),
        user_id: @json($userId),
        device_serial: @json($deviceSerial),
        response_message: @json($responseMessage)
    };

    fetch('/admin/cooperative/{{ $agribusinessId }}/monitoring-activities/export', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
        },
        body: JSON.stringify({
            ...filters,
            include_relations: 'basic'
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert(data.message + '\n\nTotal records: ' + data.total_records);
        } else {
            alert('Export failed: ' + (data.error || 'Unknown error'));
        }
    })
    .catch(error => {
        alert('Export failed: ' + error.message);
    });
}

function showActivityDetails(activityId) {
    // Redirect to Nova detail page
    window.location.href = '/admin/resources/monitoring-activities/' + activityId;
}
</script>
@endpush
