@extends('backend.layouts.app')

@section('section-title') 
    <b class="text-uppercase">Gestion des Scellés - Liste des Coopératives</b> 
@endsection

@section('content')
    @can('manageSealedFormats')
        <div class="pt-4">
            <a href="{{ route('backend.sealeds.formats') }}" class="btn btn-primary">Gérer les règles des scellés</a>
        </div>
    @endcan
    @livewire('sealeds.cooperatives-list')
@endsection
