@extends('backend.layouts.app')
@section('section-title')
    <b class="uppercase"> Historique des opérations (rechargement - débit) des délégués</b>
@endsection

@section('content')
    <p class="py-4 mt-5"></p>
    @livewire('operation-delegate.operation-delegate-table')
@endsection

