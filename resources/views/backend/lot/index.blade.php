@extends('backend.layouts.app')
@section('section-title')
    @if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent())
        Générer un nouveau lot de scellés
    @else
         @if(auth()->user()->isAgribusinessAdmin())
         Liste des scellés utilisés
         @else
        Liste des lots de scellés utilisé lor de l'achat
        
        @endif
    @endif
@endsection
@section('content')
    @if(auth()->user()->isAgribusinessAdmin())
    <div ;class="max-w-7xl">
        <select wire:model="selectedStatus" class="form-control my-4 block w-48 bg-gray-100 text-gray-700 border rounded py-3 px-4 mb-1">
            <option value="">Tous</option>
            <option value="chargé">Chargé</option>
            <option value="non chargé">Non Chargé</option>
        </select>
    </div>
    @endif

    @livewire('lot.index')
@endsection
