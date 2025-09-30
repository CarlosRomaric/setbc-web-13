@extends('backend.layouts.app')
@section('section-title')
    @if(auth()->user()->agribusiness && str_starts_with(auth()->user()->agribusiness->reference ?? '', 'SC'))
        <b class="uppercase">Demande de creation de delegue</b>
    @else
        <b class="uppercase">Demande de creation de pisteur</b>
    @endif

@endsection
@section('content')

    @livewire('delegue-save.index')
@endsection
