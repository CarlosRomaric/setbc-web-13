<div class="flex flex-row">
    @if(isset($linkTwo) && !empty($linkTwo))

            <a href="{{$linkTwo}}" class="flex items-center mx-1 my-2 text-center">
                <span class="inline-block px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none btn-green hover:bg-gray-100 focus:shadow-outline">{{ $nameTwo }} <i class='fa fa-eye' ></i></span>
            </a>

    @endif
    @if(isset($linkThree) && !empty($linkThree))
        <a href="{{$linkThree}}" class="flex items-center mx-1 my-2 text-center">
            <span class="inline-block px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none btn-green hover:bg-gray-100 focus:shadow-outline">{{ $nameThree }} <i class='fa fa-eye' ></i></span>
        </a>
    @endif

    @if(isset($linkFour) && !empty($linkFour))
        <a href="{{$linkFour}}" class="flex items-center mx-1 my-2 text-center">
            <span class="inline-block px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none btn-green hover:bg-gray-100 focus:shadow-outline">{{ $nameFour }} <i class='fa fa-print' ></i></span>
        </a>
    @endif

    @if(isset($nameOne) && !empty($nameOne))
        @if($nameOne !== "Modifier")
            <a href="{{ isset($linkOne) ? $linkOne : ''}}" class="flex items-center mx-1 my-2 text-center">
                <span class="inline-block px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none cursor-pointer btn-green hover:bg-gray-100 focus:shadow-outline">{{ $nameOne }} <i class='fa fa-eye' ></i></span>
            </a>
        @else
            <a class="flex items-center mx-1 my-2 text-center" onclick="Livewire.emit('openModal', 'purchase.edit-purchase', {{ json_encode(['purchase' => $row->id]) }})">
                <span class="px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none cursor-pointer btn-green hover:bg-gray-100 focus:shadow-outline">
                    {{ $nameOne }} <i class='fa fa-edit' ></i>
                </span>
            </a>
        @endif

    @endif

     @if(isset($nameFive) && !empty($nameFive))
            <a class="flex items-center mx-1 my-2 text-center" onclick="Livewire.emit('openModal','year.purchase-print', {{ json_encode(['purchaseId' => $row->id]) }})">
                <span class="px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none cursor-pointer btn-green hover:bg-gray-100 focus:shadow-outline">
                    {{ $nameFive }} <i class='fa fa-print' ></i>
                </span>
            </a>
    @endif

    @if(isset($nameSix) && !empty($nameSix))
            <a class="flex items-center mx-1 my-2 text-center" onclick="Livewire.emit('openModal', 'reclamation.reclamation-component', {{ json_encode(['purchaseId' => $row->id]) }})">
                <span class="px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none cursor-pointer btn-green hover:bg-gray-100 focus:shadow-outline">
                    {{ $nameSix }} <i class='fa fa-exclamation-circle' ></i>
                </span>
            </a>
    @endif
</div>
