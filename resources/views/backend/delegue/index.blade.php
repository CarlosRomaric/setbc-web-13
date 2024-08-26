@extends('backend.layouts.app')

@section('section-title')

    @if(empty($recharge_request))
        <b class="uppercase">Liste des delegues</b> 
    @else
       <b class="uppercase">Demande de Rechargement</b> 
    @endif 
@endsection

@section('content')

    @if(empty($recharge_request))
        @livewire('delegue.delegue-excel')
        @livewire('delegue.index')
    @else
        
       @livewire('delegue.recharger-delegue',['recharge_request'=>$recharge_request])
    @endif

@endsection

<script>
</script>