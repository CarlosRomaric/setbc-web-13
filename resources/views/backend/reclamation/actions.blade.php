<div class="flex flex-row">
    @if(isset($linkOne) && !empty($linkOne))
            
            <a  class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', '{{$linkOne}}', {{ json_encode(['reclamationId' => $row->id]) }})" style="cursor:pointer">
                <span class="inline-block bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameOne }} <i class='fa fa-eye' ></i></span>
            </a>
         
    @endif

    @if(isset($linkTwo) && !empty($linkTwo))

            @if(auth()->user()->type=="ADMINISTRATEUR" || auth()->user()->type=="AUTRES")
            
                <a  class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', '{{$linkTwo}}', {{ json_encode(['reclamationId' => $row->id]) }})" style="cursor:pointer">
                    <span class="inline-block bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-nTwo focus:shadow-outline rounded shadow mx-1">{{ $nameTwo }}</span>
                </a>
            @else
                <a  class="flex items-center text-center my-2 mx-1"  style="cursor:pointer">
                    <span class="inline-block bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-nTwo focus:shadow-outline rounded shadow mx-1">{{ $nameTwo }}</span>
                </a>
            @endif
         
    @endif

    @if(isset($canDelete) && $canDelete)
        <button
            onclick="Livewire.emit('askDeleteReclamation', '{{ $row->id }}')"
            class="flex items-center text-center my-2 mx-1"
            style="cursor:pointer"
        >
            <span class="inline-block bg-white hover:bg-red-50 text-red-600 font-semibold py-2 px-4 border border-red-400 outline-none focus:shadow-outline rounded shadow mx-1">
                Supprimer <i class="fa fa-trash"></i>
            </span>
        </button>
    @endif

</div>
