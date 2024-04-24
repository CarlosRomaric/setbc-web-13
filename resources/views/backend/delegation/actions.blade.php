<div class="flex flex-row">
    @if(isset($linkTwo) && !empty($linkTwo))
        <a href="{{$linkTwo}}" rel="noopener" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameTwo }} <i class="fa fa-list" ></i></span>
        </a>
    @endif
    @if(isset($linkThree) && !empty($linkThree))
        <a href="{{$linkThree}}" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameThree }}</span>
        </a>
    @endif
    @if(isset($nameOne) && !empty($nameOne))
        @if($nameOne !== "Modifier")
            <a target="_blank" rel="noopener" href="{{ isset($linkOne) ? $linkOne : ''}}" class="flex items-center text-center my-2 mx-1">
                <span class="inline-block btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none cursor-pointer focus:shadow-outline rounded shadow mx-1">{{ $nameOne }}</span>
            </a>
        @else
            <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'delegation.edit-delegation', {{ json_encode(['delegation' => $row->id]) }})">
                <span class="btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                    {{ $nameOne }} <i class="fa fa-edit" ></i>
                </span>
            </a>
        @endif
    @endif
</div>
