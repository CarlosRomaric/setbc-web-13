<div class="flex flex-row flex-wrap">
    <a href="#"
       onclick="Livewire.emit('openModal', 'backup.show-json', {{ json_encode(['backupId' => $row->id]) }})"
       class="flex items-center text-center my-2 mx-1">
        <span class="btn-green inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">
            Consulter le fichier JSON <i class="fa fa-eye ml-1"></i>
        </span>
    </a>

    <a href="{{ route('backend.backup.download', ['backup' => $row->id]) }}"
       class="flex items-center text-center my-2 mx-1">
        <span class="btn-green inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">
            Télécharger <i class="fa fa-download ml-1"></i>
        </span>
    </a>
</div>
