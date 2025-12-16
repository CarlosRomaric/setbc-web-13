@extends('backend.layouts.app')
@section('section-title', 'Évolution des Types d\'Achats')

@section('content')
<div class="container mx-auto px-4 py-8">
    @livewire('purchase.purchase-evolution-chart')
</div>
@endsection