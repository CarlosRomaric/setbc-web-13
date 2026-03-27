<div class="flex flex-row">
    @if(isset($nameFor) && !empty($nameFor))
        <a  href="#" onclick="Livewire.emit('openModal', '{{$linkFor}}', {{ json_encode(['user' => $row->id]) }})" class="flex items-center text-center my-2 mx-1">
            <span class="btn-green inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameFor }} <i class="fa fa-credit-card" ></i></span>
        </a>
    @endif

    @if(isset($nameFive) && !empty($nameFive))
        <a  href="#" onclick="Livewire.emit('openModal', '{{$linkFive}}', {{ json_encode(['user' => $row->id]) }})" class="flex items-center text-center my-2 mx-1">
            <span class="btn-green inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameFive }} <i class="fa fa-credit-card" ></i></span>
        </a>
    @endif
    @if(isset($linkSix) && !empty($linkSix))
        <a  href="#" onclick="Livewire.emit('openModal', '{{$linkSix}}', {{ json_encode(['delegueId' => $row->id]) }})" class="flex items-center text-center my-2 mx-1">
            <span class="btn-green inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameSix }} <i class="fa fa-exclamation-circle" ></i></span>
        </a>
    @endif
    @if(isset($linkTwo) && !empty($linkTwo))

        <a href="{{$linkTwo}}" class="flex items-center text-center my-2 mx-1">
            <span class="btn-green inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{{ $nameTwo }} <i class="fa fa-eye" ></i></span>
        </a>
    @endif
    @if(isset($nameThree) && !empty($nameThree))
        {{-- <a onclick="confirm_status('{{$linkThree}}','{{$nameThree}}','Voulez vous vraiment {{strtolower(strip_tags($nameThree))}} le délégué {{addslashes($row->firstname)}} {{addslashes($row->lastname)}}?')"  class="flex items-center text-center my-2 mx-1 btn" style="cursor:pointer">
            <span class="inline-block btn-green bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{!! $nameThree !!}</span>
        </a> --}}
        <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'delegue.status-delegue', {{ json_encode(['delegueId'=> $row->id, 'status' => $row->is_active]) }} )">
            <button class="btn-green inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1"> {!! $nameThree !!}</button>
        </a>
    @endif


    <!-- @if(isset($nameOne) && !empty($nameOne))
        @if($nameOne !== "Modifier")
            <a href="{{$linkOne}}" class="flex items-center text-center my-2 mx-1">
                <span class="inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none cursor-pointer focus:shadow-outline rounded shadow mx-1">{{ $nameOne }}</span>
            </a>
        @else
            <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'delegue.edit-delegue', {{ json_encode(['user' => $row->id]) }})">
                <span class="btn-green bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                    {{ $nameOne }}  <i class="fa fa-edit" ></i>
                </span>
            </a>
        @endif
    @endif -->
</div>
