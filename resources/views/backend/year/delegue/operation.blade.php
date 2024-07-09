@extends('backend.layouts.app')
@section('section-title')
    <b class="uppercase">Données sur la campagne " {{ $year->name }}/ {{ $year->speculation->speculation_name }} "</b> 
    
@endsection

@section('content')
    <p class="my-4">
        <b class="uppercase"> Historique des operations (debit - credit) des delegues</b>
    </p>
    @livewire('year.operation-delegate-table',['year'=>$year])
@endsection
