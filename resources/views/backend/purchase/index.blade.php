@extends('backend.layouts.app')
@section('section-title') 
	<b class="uppercase">{{ $path ?? ''}} Historique des achats</b>
@endsection
@section('content')
	<br>
	<h4><b>{{ $agribusiness_name }}</b></h4>
    @livewire('purchase.dropdown-type-purchase')
	@livewire('purchase.index')
@endsection

