<div class="flex flex-row">
    @if(isset($linkTwo) && !empty($linkTwo))
    
        <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'lot.purchase-sealed-used', {{ json_encode(['purchaseItem' => $row->id]) }} )">
            <span class="bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                {{ $nameTwo }} <i class='fa fa-eye' ></i>
            </span>
        </a>
        <!-- <a href="{{$linkTwo}}" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameTwo }} <i class='fa fa-eye' ></i></span>
        </a> -->
        <!-- <a href="{{$linkTwo}}" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameTwo }} <i class='fa fa-eye' ></i></span>
        </a> -->
    @endif
    @if(isset($linkThree) && !empty($linkThree))
        <a href="{{$linkThree}}" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameThree }} <i class='fa fa-eye' ></i></span>
        </a>
    @endif
    @if(isset($nameOne) && !empty($nameOne))
        @if($nameOne !== "Modifier")
            <a href="{{ isset($linkOne) ? $linkOne : ''}}" class="flex items-center text-center my-2 mx-1">
                <span class="inline-block btn-green bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none cursor-pointer focus:shadow-outline rounded shadow mx-1">{{ $nameOne }} <i class='fa fa-eye' ></i></span>
            </a>
        @else
            <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'purchase.edit-purchase', {{ json_encode(['purchase' => $row->id]) }})">
                <span class="bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                    {{ $nameOne }} <i class='fa fa-edit' ></i>
                </span>
            </a>
        @endif
    @endif
</div>
