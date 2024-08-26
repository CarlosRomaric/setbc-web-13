@extends('backend.layouts.app')
@section('section-title') 
    <b class="uppercase">Liste des alertes</b>
@endsection
@section('content')
    @livewire('recharge-request.recharge-request-excel')
    @livewire('recharge-request.index')
@endsection
