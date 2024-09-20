@extends('backend.layouts.app')
@section('section-title') 
   <b class="uppercase">Liste des magasiniers</b>  
@endsection
@section('content')
   
    @livewire('magasinier.index')
@endsection
