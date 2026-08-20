@extends('backend.layouts.app')

@section('section-title')
    <b class="uppercase">Guide utilisateur</b>
@endsection

@section('content')
    @php
        // Une seule question posée une fois, réutilisée plus bas : le bouton de
        // dépôt ne s'affiche que pour un gestionnaire. Un lecteur, lui, ne voit
        // que la liste et les boutons de téléchargement.
        $canManage = \App\Support\UserManualAccess::canManage(auth()->user());
    @endphp

    <div class="py-4">
        <div class="mb-4 p-4 rounded" style="background:#f2f5f6; border-left:4px solid #678635;">
            <p class="text-sm text-gray-700">
                Cet écran rassemble les <b>guides utilisateur au format PDF</b> : manuels de prise en main,
                modes opératoires, notes de version. Les utilisateurs autorisés peuvent les consulter et
                les télécharger.
            </p>
            @if ($canManage)
                <p class="text-sm text-gray-600 mt-2">
                    Vous disposez du droit de <b>gestion</b> : vous pouvez déposer un nouveau guide,
                    corriger sa fiche ou le retirer. Un guide retiré est effacé du serveur.
                </p>
            @endif
        </div>

        @if ($canManage)
            <div class="flex justify-end pt-2 pb-4 gap-2">
                {{-- Ouvre le popup du formulaire, en mode « dépôt » (sans id). --}}
                <a onclick="Livewire.emit('openModal', 'manual-user.create-manual-user')" class="btn-primary" style="cursor:pointer;">
                    Déposer un guide <i class="fa fa-plus" aria-hidden="true"></i>
                </a>
            </div>
        @endif

        @livewire('manual-user.manual-user-table')
    </div>
@endsection
