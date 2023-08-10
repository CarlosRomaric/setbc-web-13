@extends('backend.layouts.app')
@section('section-title') 
    Historique des chargements
@endsection
@section('content')
    <h1 class="text-2xl font-semibold pt-3 pb-2">Magasin:  {{ $chargement->chargementItems[0]->storage->name }}</h1>
    <h3 class="text-1xl font-semibold pt-2 pb-2">Quantité Demandé: {{ $chargement->quantity }}</h3>
    <h3 class="text-1xl font-semibold pt-2 pb-6">Quantité chargé: {{ $chargement->load_quantity }}</h3>
    @livewire('chargement-item.index')
@endsection
