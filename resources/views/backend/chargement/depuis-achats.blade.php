@extends('backend.layouts.app')
@section('section-title')
    <b class="uppercase">Constituer un chargement depuis les achats</b>
@endsection
@section('content')

    @livewire('chargement.constituer-depuis-achats', ['chargement' => $chargementId])
@endsection
