@extends('backend.layouts.app')
@section('section-title') 
        <b class="uppercase">Liste des paiements en attente</b> 
@endsection
@section('content')
    @livewire('paiement-failed.index')
@endsection
