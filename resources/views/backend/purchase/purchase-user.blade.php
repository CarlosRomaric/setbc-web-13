@extends('backend.layouts.app')
@section('section-title') 
	<b class="uppercase">{{ $path ?? ''}} Historique des achats </b>
@endsection
@section('content')
	<br>
	<h4><b>{{$user_type}}: {{ $user_name}}</b></h4>	
	<br>

	@livewire('purchase.dropdown-type-purchase')

	@if(!empty($agribusiness_id))

		@livewire('purchase.purchase-user-table', ['delegueId' => $user->id, 'agribusiness_id'=>$agribusiness_id])

	@else
    	@livewire('purchase.purchase-user-table', ['delegueId' => $user->id])

	@endif

@endsection
