@extends('backend.layouts.app')

@section('section-title') <b class="text-uppercase">Liste des Demandes de création de coopératives  {{ !is_null(session()->get('delegation_id'))==true ? '/ Délégation '.$delegation->delegation_name : '' }}</b> @endsection

@section('content')
    @livewire('agribusiness-sign.table')
@endsection