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

    @livewire('cooperative-activities-table', [
        'agribusinessId' => $agribusiness->id,
        'agribusinessReference' => $agribusiness->reference
    ])
</div>
@endsection

@push('styles')
<style>
    .json-preview {
        max-height: 100px;
        overflow: hidden;
        font-size: 0.85rem;
        font-family: 'Courier New', monospace;
    }
</style>
@endpush

@push('scripts')
<script>
function exportActivities() {
    if (!confirm('Export filtered activities as JSON file?')) {
        return;
    }

    // Get the Livewire component instance
    const livewireComponent = window.Livewire.find(
        document.querySelector('[wire\\:id]').getAttribute('wire:id')
    );

    const filters = {
        activity_type: livewireComponent.get('activityType'),
        status: livewireComponent.get('status'),
        departement: livewireComponent.get('departement'),
        date_from: livewireComponent.get('dateFrom'),
        date_to: livewireComponent.get('dateTo'),
        path: livewireComponent.get('path'),
        sealed_number: livewireComponent.get('sealedNumber'),
        method: livewireComponent.get('method'),
        farmer_id: livewireComponent.get('farmerId'),
        user_id: livewireComponent.get('userId'),
        device_serial: livewireComponent.get('deviceSerial'),
        response_message: livewireComponent.get('responseMessage')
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

    fetch(`/admin/cooperative/{{ $agribusiness->id }}/monitoring-activities/export?${params.toString()}`, {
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
