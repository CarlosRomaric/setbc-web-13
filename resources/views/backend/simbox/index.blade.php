@extends('backend.layouts.app')
@section('section-title') 
 <b class="uppercase">Liste des numeros de la Simbox</b>
@endsection
@section('content')
    <div class="bg-white text-gray-500 border-gray-800 rounded shadow-xl overflow-hidden max-w-sm my-4">
      <p class="p-3">  
            <label for="" class="uppercase text-red-500">Delegation regionale:</label> {{ $delegation->delegation_name }} 
      </p>
    </div>
    <button class="btn-primary my-5"  onclick="Livewire.emit('openModal','simbox.create-simbox',{{ json_encode(['delegation'=>$delegation->id]) }} )">Ajouter un numéro</button>
    @livewire('simbox.simbox-table', ['delegation'=>$delegation->id])
@endsection