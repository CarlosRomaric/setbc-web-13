@extends('backend.layouts.app')
@section('section-title') 
   <b class="uppercase">Liste des producteurs </b> 
@endsection
@section('content')


    @livewire('farmer.farmer-excel')
    @livewire('farmer.index')

@endsection
