@extends('backend.layouts.app')
@section('section-title') 
    @if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent())
        Générer un nouveau lot de scellés
    @else
        Liste des lots de scellés
    @endif
@endsection
@section('content')
    @livewire('lot.index',["data"=>$data])
@endsection
