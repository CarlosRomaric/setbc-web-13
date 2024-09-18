@extends('backend.layouts.app')
@section('section-title') 
    <b class="uppercase">Demande de creation de delegue</b>  @endsection
@section('content')
    
    @livewire('delegue-save.index')
@endsection