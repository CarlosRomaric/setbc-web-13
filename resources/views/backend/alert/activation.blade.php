@extends('backend.layouts.app')
@section('section-title') 
    Liste des alertes d'activation
@endsection
@section('content')
    <div class="mt-5"></div>
    @livewire('alert.alert-activation')
@endsection
