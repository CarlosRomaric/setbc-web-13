@extends('backend.layouts.app')
@section('section-title') 
    <b class="uppercasse">Liste des spéculations </b>
@endsection
@section('content')
    @livewire('speculation.index')
@endsection
