@extends('backend.layouts.app')
@section('section-title') 
    <b class="uppercase">Liste des magasins</b> 
@endsection
@section('content')
    @livewire('storage.storage-excel')
    @livewire('storage.index')
@endsection
