@extends('backend.layouts.app')
@section('section-title')
    <b class="uppercase my-5">Coopératives actives</b>
@endsection
@section('content')
    <div class="py-4">
        @livewire('agribusiness.agribusiness-active-table')
    </div>
@endsection
