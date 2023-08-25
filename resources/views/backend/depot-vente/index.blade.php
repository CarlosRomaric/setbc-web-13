@extends('backend.layouts.app')
@section('section-title') 
    <button onclick="go_back()" class="btn btn-primary btn-sm"> <i class="fa fa-arrow-left"></i> </button>
    Dépôt Vente 
@endsection
@section('content')
    
    @livewire('depot-vente.depotvente-table')
@endsection