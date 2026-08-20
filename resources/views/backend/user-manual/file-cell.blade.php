{{-- Le fichier : son nom d'origine et sa taille.
     Si le PDF a disparu du disque (ménage manuel, restauration partielle), on le
     dit ici plutôt que de laisser l'utilisateur cliquer sur un lien qui échouera. --}}
<div class="flex flex-col">
    <span class="flex items-center gap-2">
        <i class="fa fa-file-pdf-o text-red-600" aria-hidden="true"></i>
        <span>{{ $row->original_name }}</span>
    </span>
    @if ($row->fileExists())
        <span class="text-xs text-gray-400">{{ $row->readable_size }}</span>
    @else
        <span class="text-xs text-red-500">Fichier introuvable sur le serveur</span>
    @endif
</div>
