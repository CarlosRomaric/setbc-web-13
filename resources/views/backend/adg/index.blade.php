@extends('backend.layouts.app')
@section('section-title') <b class="uppercase">Liste des Gestionnaires de chargements</b>  @endsection
@section('content')
    @livewire('adg.adg-excel')
    @livewire('adg.index')  
@endsection