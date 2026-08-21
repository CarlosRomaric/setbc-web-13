@extends('backend.layouts.app')

@section('section-title')
    <b class="uppercase">Guide utilisateur</b>
@endsection

@section('content')
    <div class="py-4">
        <div class="mb-4 p-4 rounded" style="background:#f2f5f6; border-left:4px solid #678635;">
            <p class="text-sm text-gray-700">
                Cet écran rassemble les <b>guides utilisateur au format PDF</b> : manuels de prise en main,
                modes opératoires, notes de version. Cliquez sur <b>Consulter</b> pour ouvrir un document.
            </p>
            {{-- Le dire explicitement évite la question qui reviendrait sinon :
                 « où est le bouton pour ajouter un guide ? ». Il n'y en a pas, et
                 ce n'est pas un manque de droits. --}}
            <p class="text-sm text-gray-600 mt-2">
                Les guides sont déposés directement sur le serveur par l'équipe technique ; il n'y a rien
                à envoyer depuis cet écran.
            </p>
        </div>

        @livewire('manual-user.manual-user-table')
    </div>
@endsection
