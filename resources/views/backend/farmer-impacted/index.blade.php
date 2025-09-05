@extends('backend.layouts.app')
@section('section-title') Liste des producteurs Impactés @endsection
@section('content')
<div class="my-10">

        @livewire('farmer-impacted.farmer-impacted-table')
</div>

@endsection
