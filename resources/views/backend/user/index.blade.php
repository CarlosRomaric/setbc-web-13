@extends('backend.layouts.app')
@section('section-title') 
   <b class="uppercase">Liste des utilisateurs </b> 
@endsection
@section('content')
    @livewire('user.index')
   
@endsection
