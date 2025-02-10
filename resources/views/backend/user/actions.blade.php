<div class="flex flex-row">
    @if(isset($nameTwo) && !empty($nameTwo))
        <a href="{{ isset($linkTwo) ? $linkTwo : "" }}" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block btn-green bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">
                {{ $nameTwo }} <i class='fa fa-lock' ></i>
            </span>
        </a>
    @endif
    @if(isset($nameThree) && !empty($nameThree))
        <a href="{{isset($linkThree) ? $linkThree : "" }}" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">
                {{ $nameThree }}
            </span>
        </a>
    @endif
    @if(isset($nameOne) && !empty($nameOne))
        @if($nameOne !== "Modifier")
            <a href="{{ isset($linkOne) ? $linkOne : ''}}" class="flex items-center text-center my-2 mx-1">
                <span class="inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none cursor-pointer focus:shadow-outline rounded shadow mx-1">{{ $nameOne }}</span>
            </a>
        @else
            <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'user.edit-user', {{ json_encode(['user' => $row->id]) }})">
                <span class="bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                    {{ $nameOne }} <i class='fa fa-edit' ></i>
                </span>
            </a>
        @endif
           
    @endif

    @if(isset($nameFour) && !empty($nameFour))
           
           <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', '{{ $linkFour }}', {{ json_encode(['userId' => $row->id]) }})">
           <span class="btn-green inline-block hover:bg-gray-100 hover:text-gray-900   font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
               {{ $nameFour}} <i class="fa fa-exclamation-circle" ></i>
           </span>
       </a>
   @endif
</div>
