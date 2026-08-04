@extends('backend.layouts.app')

@section('section-title')
    <b class="uppercase">Frais</b>
@endsection

@section('content')
    <div class="py-4">
        {{--
            Le rappel le plus important de l'écran, et il est volontairement en
            haut : ces frais ne sont PAS prélevés. Sans cette phrase, un
            gestionnaire pourrait croire qu'en saisissant un barème il déclenche
            une facturation — et hésiter à corriger un taux faux.
        --}}
        <div class="mb-4 p-4 rounded" style="background:#f2f5f6; border-left:4px solid #678635;">
            <p class="text-sm text-gray-700">
                Ce barème est <b>purement informatif</b> : il sert à afficher les frais dans l'application
                mobile, avant la validation d'un achat. <b>Aucun montant n'est prélevé</b> et rien n'est
                retranché de ce que reçoit le producteur.
            </p>
            <p class="text-sm text-gray-600 mt-2">
                Les deux valeurs sont des <b>taux en pourcentage</b> : saisissez <b>1</b> pour 1 %,
                <b>20</b> pour 20 %. C'est l'application mobile qui les applique au montant de l'achat.
            </p>
            <p class="text-sm text-gray-600 mt-2">
                Un seul barème est en vigueur à la fois ; les précédents restent visibles ici comme
                historique. Un barème enregistré est vu par les appareils à leur prochaine synchronisation.
            </p>
        </div>

        <div class="flex justify-end pt-2 pb-4 gap-2">
            {{-- Ouvre le popup du formulaire, en mode « création » (sans id). --}}
            <a onclick="Livewire.emit('openModal', 'fee.create-fee')" class="btn-primary" style="cursor:pointer;">
                Nouveau barème <i class="fa fa-plus" aria-hidden="true"></i>
            </a>
        </div>

        @livewire('fee.fee-table')
    </div>
@endsection
