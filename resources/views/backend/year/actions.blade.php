<div class="flex flex-row">

    @if(isset($linkThree))
        <a href="#" class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'year.show-year', {{ json_encode(['year' => $row->id]) }})" >
            <span class="inline-block btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameThree }} <i class="fa fa-eye" ></i ></span>
        </a>
    @endif
    @if(isset($linkTwo) && !empty($linkTwo))
        <a href="#" onclick="enable_year('{{$linkTwo}}')" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameTwo }} <i class="fa fa-check" ></i> </span>
        </a>
    @endif
    @if(isset($nameOne) && !empty($nameOne))
        @if($nameOne !== "Modifier")
            <a href="{{ isset($linkOne) ? $linkOne : ''}}" class="flex items-center text-center my-2 mx-1">
                <span class="btn-green inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none cursor-pointer focus:shadow-outline rounded shadow mx-1">{!! $nameOne !!} <i class="fa fa-check" ></i> </span>
            </a>
        @else
            <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'year.edit-year', {{ json_encode(['year' => $row->id]) }})">
                <span class="btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                    {{ $nameOne }}  <i class="fa fa-edit" ></i> 
                </span>
            </a>
        @endif
    @endif
</div>
