@extends('backend.layouts.app')

@section('section-title')

    @if(empty($recharge_request))
         Liste des délégués
    @else
        Demande de Rechargement
    @endif 
@endsection

@section('content')

    @if(empty($recharge_request))
   
        @livewire('delegue.index')
    @else
        
       @livewire('delegue.recharger-delegue',['recharge_request'=>$recharge_request])
    @endif

@endsection

<script>
</script>