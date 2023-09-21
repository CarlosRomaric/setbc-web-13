@extends('backend.layouts.app')
@section('section-title') 
    <b class="uppercase">Liste des alertes de demande de scellé</b>
@endsection
@section('content')
    @livewire('alert.index')
@endsection
