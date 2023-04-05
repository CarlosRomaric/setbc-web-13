@extends('backend.layouts.app')
@section('section-title') {{ $path ?? ''}} Historique des achats @endsection
@section('content')
	<br>
	<h4><b>{{$user_type}}: {{ $user_name}}</b></h4>	
	<br>

    @livewire('purchase.purchase-user-table')
@endsection
