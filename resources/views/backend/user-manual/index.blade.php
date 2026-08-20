@extends('backend.layouts.app')

@section('section-title')
    <b class="uppercase">Guide utilisateur</b>
@endsection

@section('content')
    <div class="py-4">
        <div class="mb-4 p-4 rounded" style="background:#f2f5f6; border-left:4px solid #678635;">
            <p class="text-sm text-gray-700">
                Cet écran rassemble les <b>guides utilisateur au format PDF</b> : manuels de prise en main,
                modes opératoires, notes de version. Les utilisateurs autorisés peuvent les consulter et
                les télécharger.
            </p>
            @if (\App\Support\UserManualAccess::canManage(auth()->user()))
                <p class="text-sm text-gray-600 mt-2">
                    Vous disposez du droit de <b>gestion</b> : vous pourrez déposer, remplacer et retirer
                    des guides depuis cet écran.
                </p>
            @endif
        </div>

        {{--
            Le tableau des guides et le formulaire de dépôt arrivent dans la
            tranche suivante. Cette page existe déjà pour que le lien du menu
            latéral et sa permission puissent être posés, livrés et vérifiés
            séparément — une tranche, une branche.
        --}}
        <div class="bg-white rounded shadow p-8 text-center">
            <i class="fa fa-file-pdf-o fa-2x text-gray-400" aria-hidden="true"></i>
            <p class="text-gray-600 mt-3">Aucun guide n'est encore disponible.</p>
        </div>
    </div>
@endsection
