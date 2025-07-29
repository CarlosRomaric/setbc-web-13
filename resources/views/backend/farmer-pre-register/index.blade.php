@extends('backend.layouts.app')
@section('section-title') Liste des producteurs Pré-enregistrés @endsection
@section('content')
<div class="my-10">

     @livewire('farmer-pre-register.farmer-pre-register-table')
</div>

@endsection
