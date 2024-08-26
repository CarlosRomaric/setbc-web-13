@extends('backend.layouts.app')
@section('section-title') 
    <b class="uppercase">Liste des chargements</b> 
@endsection
@section('content')
    @livewire('chargement.chargement-excel')
    @livewire('chargement.index')
@endsection
