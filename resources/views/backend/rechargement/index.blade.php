@extends('backend.layouts.app')
@push('styles')
<style>
.rechargement .rounded {
    border-radius: 8.25rem;
}
</style>
@endpush
@section('section-title') 
    <b class="uppercase">Rechargement</b> 
@endsection
@section('content')
    @canany(['RECHARGEMENT LISTE'])
        <div class="  pt-2 pb-4">
            <a href="{{route('backend.rechargements.show')}}" class="btn-primary" style="float:right">Historique des demandes (Banque) <i class="fa fa-list" ></i></a>
        </div>
    @endcanany
	<br><br>

    
    
    @livewire('rechargement.create-rechargement')
@endsection
