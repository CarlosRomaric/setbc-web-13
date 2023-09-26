@extends('backend.layouts.app')
@section('section-title') 
    <b class="uppercase">Liste des delegations</b>
@endsection
@section('content')
    @livewire('delegation.index')
@endsection
