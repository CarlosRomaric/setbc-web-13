@extends('backend.layouts.app')

@section('section-title')
    <b class="uppercase">Liste des sauvegardes des données du TPE</b>
@endsection

@section('content')
    @livewire('backup.index')
@endsection
