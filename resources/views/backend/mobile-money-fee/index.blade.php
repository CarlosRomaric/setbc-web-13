@extends('backend.layouts.app')

@section('section-title')
    <b class="uppercase">Frais Mobile Money</b>
@endsection

@section('content')
    <div class="py-4">
        {{--
            Le rappel le plus important de l'écran, et il est volontairement en
            haut : ces frais ne sont PAS prélevés. Sans cette phrase, un
            gestionnaire pourrait croire qu'en saisissant une règle il déclenche
            une facturation — et hésiter à corriger un tarif faux.
        --}}
        <div class="mb-4 p-4 rounded" style="background:#f2f5f6; border-left:4px solid #678635;">
            <p class="text-sm text-gray-700">
                Cette grille est <b>purement informative</b> : elle sert à afficher les frais dans
                l'application mobile, avant la validation d'un achat. <b>Aucun montant n'est prélevé</b>
                et rien n'est retranché de ce que reçoit le producteur.
            </p>
            <p class="text-sm text-gray-600 mt-2">
                Une règle enregistrée est visible par les appareils à leur prochaine synchronisation.
            </p>
        </div>

        <div class="flex justify-end pt-2 pb-4 gap-2">
            {{-- Ouvre le popup du formulaire, en mode « ajout » (sans id de règle). --}}
            <a onclick="Livewire.emit('openModal', 'mobile-money-fee.create-mobile-money-fee')" class="btn-primary" style="cursor:pointer;">
                Ajouter une règle <i class="fa fa-plus" aria-hidden="true"></i>
            </a>
        </div>

        @livewire('mobile-money-fee.mobile-money-fee-table')
    </div>
@endsection
