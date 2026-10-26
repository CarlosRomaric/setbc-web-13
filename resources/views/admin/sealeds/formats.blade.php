@extends('backend.layouts.app')

@section('section-title')
    <b class="text-uppercase">Règles des scellés</b>
@endsection

@section('content')
    @livewire('sealeds.format-manager')
@endsection
