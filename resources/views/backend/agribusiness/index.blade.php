@extends('backend.layouts.app')

@section('section-title') 
    <b class="text-uppercase">Liste des coopératives  {{ !is_null(session()->get('delegation_id')) && $delegation ? '/ Délégation '.$delegation->delegation_name : '' }}</b> 
@endsection

@section('content')

    @livewire('agribusiness.index',['delegationCoop'=> $delegation ? $delegation->id : null])
@endsection
