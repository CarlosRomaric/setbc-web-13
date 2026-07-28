<div class="flex flex-row">
    @if(isset($linkTwo) && !empty($linkTwo))
        <a href="{{$linkTwo}}" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameTwo }}  <i class="fa fa-eye" ></i></span>
        </a>
    @endif
    @if(isset($linkThree) && !empty($linkThree))
        <a href="{{$linkThree}}" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameThree }}</span>
        </a>
    @endif
    @if(isset($nameOne) && !empty($nameOne))
        @if($nameOne !== "Modifier")
            <a href="{{ isset($linkOne) ? $linkOne : ''}}" class="flex items-center text-center my-2 mx-1">
                <span class="inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none cursor-pointer focus:shadow-outline rounded shadow mx-1">{{ $nameOne }}</span>
            </a>
        @else
            <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'farmer.edit-farmer', {{ json_encode(['farmer' => $row->id]) }})">
                <span class="bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                    {{ $nameOne }}  <i class="fa fa-edit" ></i>
                </span>
            </a>
        @endif
    @endif

    @if(isset($mobileMoneyFarmerId) && !empty($mobileMoneyFarmerId))
        <a class="flex items-center mx-1 my-2 text-center cursor-pointer" onclick="Livewire.emit('openModal','farmer.mobile-money-numbers', {{ json_encode(['farmer' => $mobileMoneyFarmerId]) }})">
            <span class="inline-block px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none btn-green hover:bg-gray-100 focus:shadow-outline">
                Numéro Mobile Money <i class="fa fa-mobile"></i>
            </span>
        </a>
    @endif

     @if(isset($nameFive) && !empty($nameFive))
            <a class="flex items-center mx-1 my-2 text-center" onclick="Livewire.emit('openModal','farmer-pre-register.farmer-pre-register-show', {{ json_encode(['farmerId' => $row->id]) }})">
                <span class="px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none cursor-pointer btn-green hover:bg-gray-100 focus:shadow-outline">
                    {{ $nameFive }} <i class='fa fa-eye' ></i>
                </span>
            </a>
    @endif
</div>
