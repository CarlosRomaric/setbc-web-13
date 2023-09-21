@extends('backend.layouts.app')
@section('section-title') 
    <b class="uppercase">Liste des rôles</b> 
@endsection
@section('content')
    @livewire('role.index')
@endsection
