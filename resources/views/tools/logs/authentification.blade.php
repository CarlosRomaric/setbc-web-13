@extends('backend.layouts.app')
@section('section-title') Log des authentifications @endsection
@section('content')
    <div class="py-4">
        @livewire('log.authentification-log-table')
    </div>
@endsection
