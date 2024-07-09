
@extends('backend.layouts.app')
@section('section-title')
    <b class="uppercase">Données sur la campagne " {{ $year->name }}/ {{ $year->speculation->speculation_name }} "</b> 
@endsection
@section('content')
<p class="my-4">
    <label for="" class="uppercase text-2xl">Liste des paiements en attente</label>
</p>

<div class="my-5">
  @livewire('year.paiement-failed-table', ['year'=>$year])
</div>

@endsection

<script src="https://code.jquery.com/jquery-3.6.0.js" integrity="sha256-H+K7U5CnXl1h5ywQfKtSj8PCmoN9aaq30gDh27Xc0jk=" crossorigin="anonymous"></script>
