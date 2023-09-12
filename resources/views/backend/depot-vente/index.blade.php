@extends('backend.layouts.app')
@section('section-title') 
    <button onclick="go_back()" class="btn btn-primary btn-sm"> <i class="fa fa-arrow-left"></i> </button>
    Dépôt Vente 
@endsection
@section('content')

<div class="bg-white p-4 rounded shadow-xl overflow-hidden max-w-sm my-4">
    <h1 class="text-1xl text-red font-semibold pt-3 ">Monatnt Total du Dépôt vente : <b class="text-red-700">{{ $montantTotal }}</b></h1><br>
    <h1 class="text-1xl text-red font-semibold  pb-2">Quantité Total du Dépôt vente : <b class="text-red-700">{{ $quantiteTotal }} / 40 T</b></h1><br>
</div>
    @livewire('depot-vente.depotvente-table')
@endsection