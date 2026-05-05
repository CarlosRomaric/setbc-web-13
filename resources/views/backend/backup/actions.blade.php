<div class="flex flex-row flex-wrap">
    <a href="#"
       onclick="Livewire.emit('openModal', 'backup.show-json', {{ json_encode(['backupId' => $row->id]) }})"
       class="flex items-center mx-1 my-2 text-center">
        <span class="inline-block px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none btn-green hover:bg-gray-100 focus:shadow-outline">
            Consulter <i class="ml-1 fa fa-eye"></i>
        </span>
    </a>

    <a href="{{ route('backend.backup.download', ['backup' => $row->id]) }}"
       class="flex items-center mx-1 my-2 text-center">
        <span class="inline-block px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none btn-green hover:bg-gray-100 focus:shadow-outline">
            Télécharger <i class="ml-1 fa fa-download"></i>
        </span>
    </a>

    @can('BACKUP SUPPRESSION')
    <button type="button"
            onclick="if(confirm('Êtes-vous sûr de vouloir supprimer cette sauvegarde ? Cette action est irréversible.')) { Livewire.emit('deleteBackup', '{{ $row->id }}'); }"
            class="flex items-center mx-1 my-2 text-center">
        <span class="inline-block px-4 py-2 mx-1 font-semibold text-white bg-red-600 border border-red-700 rounded shadow outline-none hover:bg-red-700 focus:shadow-outline">
            Supprimer <i class="ml-1 fa fa-trash"></i>
        </span>
    </button>
    @endcan
</div>
