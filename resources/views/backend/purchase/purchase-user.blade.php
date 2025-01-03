@extends('backend.layouts.app')
@section('section-title') 
	<b class="uppercase">{{ $path ?? ''}} Historique des achats </b>
@endsection
@section('content')
	<br>
	<h4><b>{{$user_type}}: {{ $user_name}}</b></h4>	
	<br>

	@livewire('purchase.dropdown-type-purchase')

    @livewire('purchase.purchase-user-table', ['delegueId' => $user->id])
@endsection
