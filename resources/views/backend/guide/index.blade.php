@extends('backend.layouts.app')

@section('section-title')
    <b class="uppercase">Guide interactif</b>
@endsection

@section('content')
    @livewire('guide.manage-guide-questions')
@endsection
