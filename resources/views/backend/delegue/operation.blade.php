@extends('backend.layouts.app')
@section('section-title')
    <b class="uppercase"> Historique des operations (debit - credit) des delegues</b>
@endsection

@section('content')
    <p class="py-4 mt-5"></p>
    @livewire('operation-delegate.operation-delegate-excel')
    @livewire('operation-delegate.operation-delegate-table')
@endsection

