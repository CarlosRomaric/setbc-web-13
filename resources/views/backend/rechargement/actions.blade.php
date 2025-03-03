<div class="flex flex-row text-center">

    @if(isset($nameOne) && !empty($nameOne))
    <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'rechargement.rechargement-reclamation', {{ json_encode(['rechargementId' => $row->id, 'typeRechargement'=>$typeRechargement]) }})">
                <span class="bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                    {{ $nameOne }} <i class='fa fa-exclamation-circle' ></i>
                </span>
    </a>
    @endif
</div>
