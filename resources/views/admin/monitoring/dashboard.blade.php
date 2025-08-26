@extends('layouts.app')

@section('title', 'Monitoring Dashboard')

@section('content')
<div class="container-fluid">
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Tableau de Bord Monitoring</h1>
    </div>

    @livewire('monitoring-dashboard')
</div>
@endsection

@push('scripts')
<script>
    // Auto-refresh every 30 seconds
    setInterval(function() {
        Livewire.emit('refresh');
    }, 30000);
</script>
@endpush