@extends('backend.layouts.app')

@section('content')
<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h2 class="mb-1">Monitoring Activities</h2>
                    <p class="text-muted mb-0">
                        Cooperative: <strong>{{ $agribusiness->name }}</strong> ({{ $agribusiness->reference }})
                    </p>
                </div>
                <div>
                    <a href="/admin/resources/agribusinesses/{{ $agribusiness->id }}" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Cooperative
                    </a>
                </div>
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
    .activity-badge {
        font-size: 0.75rem;
        padding: 0.25rem 0.5rem;
    }

    .filter-card {
        background: #f8f9fa;
        border: 1px solid #dee2e6;
        border-radius: 0.5rem;
    }

    .activity-row:hover {
        background-color: #f8f9fa;
    }

    .json-preview {
        max-height: 100px;
        overflow: hidden;
        font-size: 0.85rem;
        font-family: 'Courier New', monospace;
    }
</style>
@endpush
