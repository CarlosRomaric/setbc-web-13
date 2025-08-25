@extends('backend.layouts.app')

@section('section-title') 
    <b class="text-uppercase">Gestion des Scellés - Liste des Coopératives</b> 
@endsection

@section('content')
    @livewire('sealeds.cooperatives-list')
@endsection