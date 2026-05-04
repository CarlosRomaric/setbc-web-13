@extends('backend.layouts.app')
@section('section-title')
    @if(auth()->user()->agribusiness && str_starts_with(auth()->user()->agribusiness->reference ?? '', 'SC'))

            <b class="uppercase"> Liste des  demandes de création délégués</b>
    @else
            @if(in_array(auth()->user()->type, ['AUTRES', 'DELEGATION', 'CONSEIL']))
            <b class="uppercase"> Liste des demandes de création délégué / Pisteur </b>
        @else
            <b class="uppercase"> Liste des  demandes de création pisteur </b>
        @endif
    @endif

@endsection
@section('content')

    @livewire('delegue-save.index')
@endsection
