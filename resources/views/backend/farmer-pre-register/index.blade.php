@extends('backend.layouts.app')
@section('section-title') Liste des producteurs Pré-enregistrés @endsection
@section('content')
<div class="my-10">
     <select class="appearance-none block  bg-gray-100 text-gray-700 border rounded W-100
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" wire:model="">
        <option value="">Filtre</option>
        <option value="1"> <checkbox></option>
    </select>
     @livewire('farmer-pre-register.farmer-pre-register-table')
</div>

@endsection
