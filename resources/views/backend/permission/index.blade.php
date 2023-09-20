@extends('backend.layouts.app')
@section('section-title') 
    <b class="uppercase">Liste des permissions</b> 
@endsection
@section('content')
    @livewire('permission.index')
@endsection
