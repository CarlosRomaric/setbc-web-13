@extends('backend.layouts.app')
@section('section-title') 
    <b class="uppercase">Liste des certifications</b> 
@endsection
@section('content')
    @livewire('certification.index')
@endsection
