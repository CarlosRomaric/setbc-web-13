@extends('backend.layouts.app')
@section('section-title') 
    <button onclick="go_back()" class="btn btn-primary btn-sm"> <i class="fa fa-arrow-left"></i> </button>
    <b class="uppercase">Details  du chargement</b>
@endsection
@section('content')
<div class="bg-white p-4 rounded shadow-xl overflow-hidden max-w-sm my-4">
    <h1 class="text-1xl text-red font-semibold pt-3 pb-2">Référence : <b class="text-red-700">{{ $chargement->reference }}</b></h1>
    <h2 class="text-1xl font-semibold pt-1 pb-1">Magasin:  <b class="uppercase">{{ $chargement->chargementItems->first() ? ($chargement->chargementItems->first()->storage ? $chargement->chargementItems->first()->storage->name : 'Non défini') : 'Non défini' }}</b></h2>
    <h3 class="text-1xl font-semibold pt-1 pb-1">Quantité demandée: {{ $chargement->quantity }} Kg</h3>
    <h3 class="text-1xl font-semibold pt-1 pb-1">Quantité chargée: {{ $chargement->getLoadedQuantity() }} Kg</h3>
    <h3 class="text-1xl font-semibold pt-1 pb-1">Nombre de sacs: {{ $chargement->chargementItems->count() }}</h3>
    <h3 class="text-1xl font-semibold pt-1 pb-1">Campagne: <b class="uppercase">{{ $chargement->year->name ?? '-' }}</b></h3>
    <h3 class="text-1xl font-semibold pt-2 pb-6">Statut du chargement: <b class="text-green-600 uppercase"> {{$chargement->status  }}</b></h3>
</div>
   
    @livewire('chargement-item.index',['referenceChargement'=>$chargement->reference])
@endsection
