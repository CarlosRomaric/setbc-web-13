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

    // Get the Livewire component instance
    const livewireElement = document.querySelector('[wire\\:id]');
    if (!livewireElement) {
        alert('Erreur: Composant Livewire introuvable');
        return;
    }

    const componentId = livewireElement.getAttribute('wire:id');
    const livewireComponent = window.Livewire.find(componentId);

    if (!livewireComponent) {
        alert('Erreur: Instance Livewire introuvable');
        return;
    }

    // Helper function to get Livewire property value
    const getLivewireProperty = (propertyName) => {
        try {
            // Livewire 2.x stores data in different ways, try them all
            let value = null;

            // Try: component.data[property]
            if (livewireComponent.data && livewireComponent.data.hasOwnProperty(propertyName)) {
                value = livewireComponent.data[propertyName];
            }
            // Try: component[property] direct access
            else if (livewireComponent.hasOwnProperty(propertyName)) {
                value = livewireComponent[propertyName];
            }
            // Try: component.$wire[property]
            else if (livewireComponent.$wire && livewireComponent.$wire.hasOwnProperty(propertyName)) {
                value = livewireComponent.$wire[propertyName];
            }

            // Return empty string if null/undefined
            return value || '';
        } catch (e) {
            console.error(`Error getting property ${propertyName}:`, e);
            return '';
        }
    };

    // Access Livewire component data
    const filters = {
        activity_type: getLivewireProperty('activityType'),
        status: getLivewireProperty('status'),
        departement: getLivewireProperty('departement'),
        date_from: getLivewireProperty('dateFrom'),
        date_to: getLivewireProperty('dateTo'),
        path: getLivewireProperty('path'),
        sealed_number: getLivewireProperty('sealedNumber'),
        method: getLivewireProperty('method'),
        farmer_id: getLivewireProperty('farmerId'),
        user_id: getLivewireProperty('userId'),
        device_serial: getLivewireProperty('deviceSerial'),
        response_message: getLivewireProperty('responseMessage'),
        json_input_key: getLivewireProperty('jsonInputKey'),
        json_input_value: getLivewireProperty('jsonInputValue'),
        json_output_key: getLivewireProperty('jsonOutputKey'),
        json_output_value: getLivewireProperty('jsonOutputValue')
    };

    // Debug: Log filters to console
    console.log('Livewire Component ID:', componentId);
    console.log('Livewire Component:', livewireComponent);
    console.log('Livewire Component Keys:', Object.keys(livewireComponent));
    if (livewireComponent.data) {
        console.log('Livewire Component Data:', livewireComponent.data);
    }
    console.log('Filters from Livewire:', filters);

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
            console.log(`Adding filter: ${key} = ${filters[key]}`);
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
            throw new Error(data.message || `HTTP error! status: ${response.status}`);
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
