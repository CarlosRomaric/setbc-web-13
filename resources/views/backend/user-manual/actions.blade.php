{{-- Les actions d'une ligne, chacune derrière SA permission.

     « Télécharger » s'affiche pour tout le monde ici : la table n'est visible
     que par qui a déjà un droit sur le module, et télécharger, c'est lire.
     « Éditer » demande MANUEL UTILISATEUR EDITION, « Supprimer » demande
     MANUEL UTILISATEUR SUPPRESSION — deux droits séparés, parce que corriger un
     titre et effacer un fichier du serveur n'engagent pas la même chose.

     ⚠️ Masquer un bouton n'est PAS une protection : c'est un confort
     d'affichage, pour ne pas proposer ce qui sera refusé. La vraie garde est
     côté serveur (AuthorizesManualUser dans les composants, abort_unless dans le
     contrôleur). Retirer l'une des deux ne se verrait pas à l'écran — et
     laisserait la porte ouverte. --}}
<div class="flex flex-row justify-center">
    @if ($row->fileExists())
        <a href="{{ route('backend.user-manuals.download', ['userManual' => $row->id]) }}"
           class="flex items-center text-center my-2 mx-1">
            <span class="btn-primary mx-1">
                Télécharger <i class="fa fa-download" aria-hidden="true"></i>
            </span>
        </a>
    @endif

    @if ($canEdit)
        {{-- Éditer : rouvre le MÊME popup que « Déposer un guide », pré-rempli.
             Le PDF y est facultatif — on peut ne corriger que le titre. --}}
        <a href="#" class="flex items-center text-center my-2 mx-1"
           onclick="Livewire.emit('openModal', 'manual-user.create-manual-user', {{ json_encode(['manualId' => $row->id]) }})">
            <span class="btn-green inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">
                Éditer <i class="fa fa-edit" aria-hidden="true"></i>
            </span>
        </a>
    @endif

    @if ($canDelete)
        {{-- Supprimer : ouvre une confirmation avant la suppression réelle. --}}
        <a href="#" class="flex items-center text-center my-2 mx-1" wire:click.prevent="askDelete('{{ $row->id }}')">
            <span class="inline-block bg-red-600 hover:bg-red-700 text-white font-semibold py-2 px-4 border border-red-600 outline-none focus:shadow-outline rounded shadow mx-1">
                Supprimer <i class="fa fa-trash" aria-hidden="true"></i>
            </span>
        </a>
    @endif
</div>
