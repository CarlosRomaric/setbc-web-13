
@extends('backend.layouts.app')
@section('section-title')
    <b class="uppercase">Données sur la campagne " {{ $year->name }}/ {{ $year->speculation->speculation_name }} "</b> 
@endsection
@section('content')

<div class="my-5">
    <p class="my-5">
        <label for="" class=" uppercase text-2xl">Liste des rechargements Via Points de vente push</label>
    </p>
    @livewire('year.rechargement-pos-table', ['year'=>$year])
</div>

@endsection

<script src="https://code.jquery.com/jquery-3.6.0.js" integrity="sha256-H+K7U5CnXl1h5ywQfKtSj8PCmoN9aaq30gDh27Xc0jk=" crossorigin="anonymous"></script>
