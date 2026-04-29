@extends('backend.layouts.app')

@section('section-title')
    <b class="uppercase">Liste des sauvegardes mobiles</b>
@endsection

@section('content')
    @livewire('backup.index')
@endsection
