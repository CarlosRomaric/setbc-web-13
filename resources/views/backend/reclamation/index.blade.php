@extends('backend.layouts.app')
@section('section-title') 
	<b class="uppercase my-5">{{ $path ?? ''}} Historique des réclamations</b>
@endsection
@section('content')
    <br> <br>
    @livewire('reclamation.reclamation-table')
@endsection