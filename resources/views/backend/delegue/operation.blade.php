@extends('backend.layouts.app')
@section('section-title')
    Historique des operations (rechargement - debit) des délégués
@endsection

@section('content')
    <p class="py-4 mt-5"></p>
    @livewire('operation-delegate.operation-delegate-table')
@endsection

