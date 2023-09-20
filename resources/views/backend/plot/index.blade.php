@extends('backend.layouts.app')
@section('section-title') 
    <b class="text-uppercase">Liste des parcelles</b> 
@endsection
@section('content')
    @livewire('plot.index')
@endsection
