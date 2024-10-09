@extends('backend.layouts.app')
@section('section-title')
    <b class="uppercase">Historique des achats "{{ $year->name }}/ {{ $year->speculation->speculation_name }} "</b> 
@endsection
@section('content')

eeeh
@php 
   
@endphp
    @php echo($year->name); @endphp
    @livewire('year.purchases-index', ['year'=>$year])
@endsection

<script src="https://code.jquery.com/jquery-3.6.0.js" integrity="sha256-H+K7U5CnXl1h5ywQfKtSj8PCmoN9aaq30gDh27Xc0jk=" crossorigin="anonymous"></script>

