@extends('backend.layouts.app')

@section('section-title') 
    <b class="text-uppercase">Gestion des Scellés - {{ App\Models\Agribusiness::find($agribusinessId)->name ?? 'Coopérative' }}</b> 
@endsection

@section('content')
    @livewire('sealeds.manage-sealeds', ['agribusinessId' => $agribusinessId])
@endsection