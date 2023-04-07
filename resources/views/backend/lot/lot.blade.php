<div class="flex flex-row">
    @if(isset($nameOne) && !empty($nameOne))
        @if($nameOne !== "Modifier")
            <a href="{{ isset($linkOne) ? $linkOne : ''}}" class="flex items-center text-center my-2 mx-1" >
                <span class="inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none cursor-pointer focus:shadow-outline rounded shadow mx-1">{{ $nameOne }}</span>
            </a>
        @else
            <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'purchase.edit-purchase', {{ json_encode(['purchase' => $row->id]) }})">
                <span class="bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                    {{ $nameOne }}
                </span>
            </a>
        @endif
    @endif
    @if(isset($linkTwo) && !empty($linkTwo))
        <a href="{{$linkTwo}}" onclick="return confirm('Etes vous sur?')"  class="flex items-center text-center my-2 mx-1">
            <span class="inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameTwo }}</span>
        </a>
    @endif
    @if(isset($linkThree) && !empty($linkThree))
        <a href="{{$linkThree}}"  onclick="return confirm('Etes vous sur?')"  class="flex items-center text-center my-2 mx-1">
            <span class="inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameThree }}</span>
        </a>
    @endif
</div>
