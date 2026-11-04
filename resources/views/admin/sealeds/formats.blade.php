@extends('backend.layouts.app')

@section('section-title')
    <b class="text-uppercase">Règles des scellés</b>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/sealed-formats.css') }}?v={{ config('app.asset_version') }}">
@endpush

@section('content')
    @livewire('sealeds.format-manager')
@endsection
