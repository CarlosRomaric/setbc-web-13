<div class="flex flex-row">
    
    @if(isset($linkTwo) && !empty($linkTwo))
        <a href="{{$linkTwo}}" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block btn-green bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameTwo }}</span>
        </a>
    @endif
    @if(isset($linkThree) && !empty($linkThree))
        <a href="{{$linkThree}}" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block btn-green bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameThree }}</span>
        </a>
    @endif
    @if(isset($linkOne) && !empty($linkOne))
        @if($nameOne !== "Modifier")
            <a href="{{$linkOne}}" class="flex items-center text-center my-2 mx-1">
                <span class="btn-green inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none cursor-pointer focus:shadow-outline rounded shadow mx-1">{{ $nameOne }} <i class="fa fa-edit" ></i></span>
            </a>
        @else
            <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'role.edit-role', {{ json_encode(['role' => $row->id]) }})">
                <span class="bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                    {{ $nameOne }}
                </span>
            </a>
        @endif
    @endif
</div>
