<div class="flex flex-row">
    @if(isset($nameThree) && !empty($nameThree))
        <a href="{{ $nameThree }}" class="flex items-center mx-1 my-2 text-center">
            <span class="inline-block px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none hover:bg-gray-100 focus:shadow-outline">{{ $nameThree }}</span>
        </a>
    @endif
    @if(isset($nameOne) && !empty($nameOne))

        @if($nameOne !== "Modifier")
            <a href="{{ isset($linkOne) ? $linkOne : '' }}" class="flex items-center mx-1 my-2 text-center">
                <span class="inline-block px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none cursor-pointer hover:bg-gray-100 focus:shadow-outline">{{ $nameOne }}</span>
            </a>
        @else
            <a class="flex items-center mx-1 my-2 text-center" onclick="Livewire.emit('openModal', 'magasinier.edit-magasinier', {{ json_encode(['user' => $row->id]) }})">
                <span class="px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none cursor-pointer btn-green hover:bg-gray-100 focus:shadow-outline">
                    {{ $nameOne }} <i class="fa fa-edit" ></i>
                </span>
            </a>
        @endif
    @endif
    @if(isset($nameTwo) && !empty($nameTwo))
        <a onclick="confirm_status('{{$linkTwo}}','{{$nameTwo}}','Voulez vous vraiment {{strtolower(strip_tags($nameTwo))}} le magasinier {{addslashes($row->firstname)}} {{addslashes($row->lastname)}}?')"  class="flex items-center mx-1 my-2 text-center btn" style="cursor:pointer">
            <span class="inline-block px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none btn-green hover:bg-gray-100 focus:shadow-outline">{!! $nameTwo !!} <i class="fa fa-lock"></i></span>
        </a>
    @endif
</div>
