@extends('backend.layouts.app')
@section('section-title')
    @if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent())
        Générer un nouveau lot de scellés
    @else
         @if(auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur())
         Liste des scellés utilisés
         @else
        Liste des lots de scellés utilisé lor de l'achat
        
        @endif
    @endif
@endsection
@section('content')
   

    @livewire('lot.index')
@endsection
