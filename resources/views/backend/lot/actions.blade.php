<div class="flex flex-row">
    @if(isset($linkTwo) && !empty($linkTwo))
        <a href="{{$linkTwo}}" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block btn-green bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{!! $nameTwo !!} <i class="fa fa-eye" ></i></span>
        </a>
    @endif
    @if(isset($linkThree) && !empty($linkThree))
        <a href="{{$linkThree}}" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{!! $nameThree !!}</span>
        </a>
    @endif
    @if(isset($nameOne) && !empty($nameOne))
        @if($nameOne !== "Modifier")
            <a href="javascript::()"  onclick="sweet_confirm('Etes vous sur de vouloir changer le statut?','{{ isset($linkOne) ? $linkOne : ''}}', '{{$user->id}}', '{{$row->id}}')"  class="flex items-center text-center my-2 mx-1">
                <span class=" btn-green inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none cursor-pointer focus:shadow-outline rounded shadow mx-1">{!! $nameOne !!}</span>
            </a>
        @else
            <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'purchase.edit-purchase', {{ json_encode(['purchase' => $row->id]) }})">
                <span class="bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                    {{ $nameOne }}  
                </span>
            </a>
        @endif
    @endif
</div>
