@extends('backend.layouts.app')

@section('section-title')
    <b class="uppercase">Proposition de Claude</b>
@endsection

@section('content')
    <div class="py-4">
        @livewire('mcp.proposal-review', ['proposalId' => $proposalId])
    </div>
@endsection
