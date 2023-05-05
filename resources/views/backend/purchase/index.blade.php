@extends('backend.layouts.app')
@section('section-title') {{ $path ?? ''}} Historique des achats @endsection
@section('content')
	<br>
	<h4><b>{{ $agribusiness_name }}</b></h4>
    @livewire('purchase.index')


@endsection
@section('script')
	<script>
		$('th.text-center span').addClass('pl-5');
	</script>
@endsection

