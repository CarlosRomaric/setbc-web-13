@extends('backend.layouts.app')
@section('section-title') Liste des scéllé  utilisté - Lot {{$lot->num}} @endsection
@section('content')
    @livewire('sealed.index')
@endsection
