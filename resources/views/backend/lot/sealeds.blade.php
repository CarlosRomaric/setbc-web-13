@extends('backend.layouts.app')
@section('section-title') 
    <b class="uppercase">Liste des scelles  utilises - Lot {{$lot->num}}</b>
@endsection
@section('content')
    @livewire('sealed.index')
@endsection
