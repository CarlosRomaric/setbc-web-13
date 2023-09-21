@extends('backend.layouts.app')
@section('section-title') 
    <!-- <button onclick="go_back()" class="btn btn-primary btn-sm"> <i class="fa fa-arrow-left"></i> </button> -->
   <b class="uppercase">Dépôt Vente </b> 
@endsection
@section('content')

<div class="bg-customPrimary-light p-4 rounded-lg shadow-xl overflow-hidden max-w-sm my-4">
    <h1 class="text-1xl text-gray-100 font-semibold pt-3 ">Montant total à régler : <b class="text-gray-100">{{ $montantTotal }}</b></h1><br>
    <h1 class="text-1xl text-gray-100 font-semibold  pb-2">Quantité total  dépôt vente : <b class="text-gray-100">{{ $quantiteTotal }} / 40 T</b></h1><br>
</div>


    @livewire('depot-vente.depotvente-table')
@endsection