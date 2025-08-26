@extends('backend.layouts.app')

@section('content')
    @livewire('tpe.device-history', ['serialNumber' => $serialNumber])
@endsection