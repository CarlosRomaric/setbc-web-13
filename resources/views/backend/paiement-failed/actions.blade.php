<div class="flex flex-row">
    @if(isset($linkTwo) && !empty($linkTwo))
        <a href="{{ isset($linkTwo) ? $linkTwo : '#'}}" class="flex  items-center text-center my-2 mx-1">
            <span class="inline-block bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameTwo }} <i class="fa fa-eye"></i> </span>
        </a>
    @endif
    @if(isset($linkThree) && !empty($linkThree))
        <a href="{{ isset($linkTwo) ? $linkThree : '' }}" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameThree }}</span>
        </a>
    @endif
    @if(isset($nameOne) && !empty($nameOne))
        @if(isset($linkOne) && !empty($linkOne))
            <a href="{{ isset($linkOne) ? $linkOne : ''}}" class="flex items-center text-center my-2 mx-1">
                <span class="inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none cursor-pointer focus:shadow-outline rounded shadow mx-1">{{ $nameOne }}</span>
            </a>
      	@else
            <a href="#" class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'paiement-failed.show', {{ json_encode(['paiementFailed' => $row->id]) }})">
                <span class="bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                    {{ $nameOne }} <span class="fa fa-question-circle"></span>
                </span>
            </a>
        @endif
    @endif


    @if(isset($nameFour) && !empty($nameFour))
             <a href="#" class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'reclamation.reclamation-paiement-failed', {{ json_encode(['purchaseId' => $row->id]) }})">
                <span class="bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                    {{ $nameFour }} <span class="fa fa-exclamation-circle"></span>
                </span>
            </a>
    @endif

</div>
