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
    // Prompt for email address
    const userEmail = '{{ auth()->user()->email ?? "" }}';
    const email = prompt('Entrez l\'adresse email pour recevoir le fichier d\'export:', userEmail);

    if (!email) {
        return; // User cancelled
    }

    // Validate email format
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailRegex.test(email)) {
        alert('Adresse email invalide. Veuillez réessayer.');
        return;
    }

    // Get Livewire component using @this from the component root
    let livewireComponent = null;
    const livewireRoot = document.querySelector('[wire\\:id]');

    if (livewireRoot && livewireRoot.__livewire) {
        // Livewire 2.x stores component in __livewire
        livewireComponent = livewireRoot.__livewire;
    }

    if (!livewireComponent) {
        alert('Erreur: Impossible de trouver le composant Livewire. Veuillez rafraîchir la page.');
        return;
    }

    // Helper function to safely get property value
    const getProp = (propName) => {
        // Try different access patterns
        if (livewireComponent.hasOwnProperty(propName)) {
            return livewireComponent[propName] || '';
        }
        if (livewireComponent.data && livewireComponent.data.hasOwnProperty(propName)) {
            return livewireComponent.data[propName] || '';
        }
        // Try via $wire or get method
        if (livewireComponent.get && typeof livewireComponent.get === 'function') {
            try {
                return livewireComponent.get(propName) || '';
            } catch (e) {
                console.warn('Could not get ' + propName + ':', e);
            }
        }
        return '';
    };

    // Read filter values from Livewire component
    const filters = {
        activity_type: getProp('activityType'),
        status: getProp('status'),
        departement: getProp('departement'),
        date_from: getProp('dateFrom'),
        date_to: getProp('dateTo'),
        path: getProp('path'),
        sealed_number: getProp('sealedNumber'),
        method: getProp('method'),
        farmer_id: getProp('farmerId'),
        user_id: getProp('userId'),
        device_serial: getProp('deviceSerial'),
        response_message: getProp('responseMessage'),
        json_input_key: getProp('jsonInputKey'),
        json_input_value: getProp('jsonInputValue'),
        json_output_key: getProp('jsonOutputKey'),
        json_output_value: getProp('jsonOutputValue')
    };

    // Debug: Log filters to console
    console.log('Livewire Component:', livewireComponent);
    console.log('Component properties:', Object.keys(livewireComponent));
    console.log('Filters collected:', filters);

    // Show loading indicator
    const exportBtn = document.querySelector('button[onclick="exportActivities()"]');
    const originalText = exportBtn.innerHTML;
    exportBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> En cours...';
    exportBtn.disabled = true;

    // Build form data
    const formData = new FormData();
    formData.append('email', email);

    // Send all filters including empty ones (backend will filter out empty values)
    Object.keys(filters).forEach(key => {
        if (filters[key] !== null && filters[key] !== undefined && filters[key] !== '') {
            formData.append(key, filters[key]);
            console.log('Adding filter: ' + key + ' = ' + filters[key]);
        }
    });

    console.log('Export - Total filters being sent:', Array.from(formData.entries()));

    // Get CSRF token (note: the meta tag uses csrf_token with underscore, not hyphen)
    const csrfToken = document.querySelector('meta[name="csrf_token"]')?.getAttribute('content') ||
                      document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    fetch(`/cooperative/{{ $agribusiness->id }}/monitoring-activities/export`, {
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
