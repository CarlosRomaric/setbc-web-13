@extends('backend.layouts.app')
@section('section-title')
    <b class="uppercase my-5">Logs de déploiement Git</b>
@endsection
@section('content')
    <div class="py-4">
        @livewire('deployment.git-log-table')
    </div>
@endsection
