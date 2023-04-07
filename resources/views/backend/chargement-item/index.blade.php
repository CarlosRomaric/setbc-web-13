@extends('backend.layouts.app')
@section('section-title') 
    Historique des chargements
@endsection
@section('content')
    @livewire('chargement-item.index')
@endsection
