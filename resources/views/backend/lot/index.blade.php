@extends('backend.layouts.app')
@section('section-title')
    @if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent())
        <b class="uppercase">Generer un nouveau lot de scelles</b>
    @else
         @if(auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur())
         <b class="uppercase">Liste des scellés utilisés</b>
         @else
         
         <b class="uppercase">Liste des lots de scellés utilisé lor de l'achat</b>

        @endif
    @endif
@endsection
@section('content')
   
    @livewire('lot.lot-excel')
    @livewire('lot.index')
@endsection
