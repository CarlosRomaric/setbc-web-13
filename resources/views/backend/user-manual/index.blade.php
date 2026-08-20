@extends('backend.layouts.app')

@section('section-title')
    <b class="uppercase">Guide utilisateur</b>
@endsection

@section('content')
    @php
        // Chaque geste a sa permission (voir App\Support\UserManualAccess). On
        // pose les questions ici, une fois, et on s'en sert plus bas : le bouton
        // « Déposer » n'est proposé qu'à qui pourra effectivement déposer.
        //
        // ⚠️ Ces @if ne PROTÈGENT rien : ils évitent de proposer une action qui
        // sera refusée. La garde réelle est dans les composants Livewire et dans
        // le contrôleur — voir AuthorizesManualUser.
        $user = auth()->user();
        $canCreate = \App\Support\UserManualAccess::canCreate($user);
        $canEdit = \App\Support\UserManualAccess::canEdit($user);
        $canDelete = \App\Support\UserManualAccess::canDelete($user);

        // La phrase qui rappelle ses droits à l'utilisateur, construite ici
        // plutôt qu'avec une suite de @if dans le texte.
        //
        // ⚠️ CE N'EST PAS UN CHOIX DE STYLE. Blade ne reconnaît PAS une directive
        // collée à un mot : « un guide@endif » n'est pas compilé, et la page
        // entière tombe en erreur 500 (« unexpected end of file, expecting
        // endif »). C'est arrivé ici même, et le test l'a attrapé.
        $droits = array_filter([
            $canCreate ? 'déposer un guide' : null,
            $canEdit ? 'corriger une fiche' : null,
            $canDelete ? 'retirer un guide' : null,
        ]);
    @endphp

    <div class="py-4">
        <div class="mb-4 p-4 rounded" style="background:#f2f5f6; border-left:4px solid #678635;">
            <p class="text-sm text-gray-700">
                Cet écran rassemble les <b>guides utilisateur au format PDF</b> : manuels de prise en main,
                modes opératoires, notes de version. Les utilisateurs autorisés peuvent les consulter et
                les télécharger.
            </p>

            {{-- On ne rappelle ses droits d'écriture qu'à qui en a au moins un :
                 pour un simple lecteur, cette phrase parlerait de boutons qu'il ne
                 voit pas, ce qui inquiète plus que ça n'informe. --}}
            @if (! empty($droits))
                <p class="text-sm text-gray-600 mt-2">
                    {{-- {{ }} échappe le HTML : on met le gras AUTOUR de la liste,
                         plutôt que des balises dans la chaîne, qui s'afficheraient
                         en toutes lettres. --}}
                    Vous pouvez <b>{{ implode(', ', $droits) }}</b>.
                    @if ($canDelete)
                        Un guide retiré est effacé du serveur : il faudra le redéposer.
                    @endif
                </p>
            @endif
        </div>

        @if ($canCreate)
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
