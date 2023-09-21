@extends('backend.layouts.app')
@section('section-title') 
    <b class="uppercase">Liste des pisteurs</b> 
@endsection
@section('content')
    @livewire('pisteur.index')
@endsection
