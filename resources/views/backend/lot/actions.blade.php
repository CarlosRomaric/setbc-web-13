<div class="flex flex-row">
  @if($row->status == 0)
    @if(isset($linkTwo) && !empty($linkTwo))
      @if(isset($row->code))
        <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'lot.purchase-sealed-used', {{ json_encode(['purchaseItem' => $row->id]) }} )">
            <span class="bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                {{ $nameTwo }} <i class='fa fa-eye' ></i>
            </span>
        </a>
      @else
        <a href="{{$linkTwo}}" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block btn-green bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{!! $nameTwo !!} <i class="fa fa-eye" ></i></span>
        </a>
      @endif
    @endif
    
    @if(isset($linkThree) && !empty($linkThree))
        <a href="{{$linkThree}}" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{!! $nameThree !!}</span>
        </a>
    @endif

    @if(isset($linkFour) && !empty($linkFour))
        <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'delegue.recharger-delegue', {{ json_encode(['recharge_request' => $row->id, 'user'=>$user]) }} )">
            <span class="bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                {!! $nameFour !!} <i class='fa fa-eye' ></i>
            </span>
        </a>
    @endif

  @endif
  @if(isset($row->code))
           <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'lot.purchase-sealed-used', {{ json_encode(['purchaseItem' => $row->id]) }} )">
            <span class="bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                {{ $nameTwo }} <i class='fa fa-eye' ></i>
            </span>
           </a>
      
  @endif
</div>
