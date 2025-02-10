<div class="flex flex-row">
    @if(isset($linkTwo) && !empty($linkTwo))
        <a href="{{$linkTwo}}" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block btn-green bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">{!! $nameTwo !!} <i class="fa fa-eye" ></i></span>
        </a>
    @endif
    @if(isset($nameThree) && !empty($nameThree))
        <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'chargement.transfert-chargement', {{ json_encode(['chargement' => $row->id]) }})">
            <span class="btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                {{ $nameThree }} <i class="fa fa-send-o" ></i>
            </span>
        </a>
    @endif
    @if(isset($nameOne) && !empty($nameOne))
        @if($nameOne !== "Modifier")
            <a href="javascript::()"  onclick="sweet_confirm('Etes vous sur de vouloir changer le statut?','{{ isset($linkOne) ? $linkOne : ''}}', '{{$user->id}}')"  class="flex items-center text-center my-2 mx-1">
                <span class=" btn-green inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none cursor-pointer focus:shadow-outline rounded shadow mx-1">{!! $nameOne !!}</span>
            </a>
        @else
            <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'chargement.edit-chargement', {{ json_encode(['chargement' => $row->id]) }})">
                <span class="btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                    {{ $nameOne }} <i class="fa fa-edit" ></i>
                </span>
            </a>
        @endif
    @endif
    @if(isset($nameFour) && !empty($nameFour))
           
            <!-- <a href="javascript::()"  onclick="sweet_destroy_confirm('Etes vous sur de vouloir Supprimer le chargement ? ','{{ isset($linkFour) ? $linkFour : '' }}', '{{ $row->id}}')"  class="flex items-center text-center my-2 mx-1">
                <span class=" btn-green inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none cursor-pointer focus:shadow-outline rounded shadow mx-1">
                    {!! $nameFour !!}
                    <i class="fa fa-trash" ></i>
                </span>
            </a> -->
            <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'chargement.delete-chargement', {{ json_encode(['chargement' => $row->id]) }})">
            <span class="btn-red inline-block hover:bg-gray-100 hover:text-gray-900   font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                {{ $nameFour }} <i class="fa fa-trash" ></i>
            </span>
        </a>
    @endif
    @if(isset($nameFive) && !empty($nameFive))
           
           <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', '{{ $linkFive }}', {{ json_encode(['chargementId' => $row->id]) }})">
           <span class="btn-green inline-block hover:bg-gray-100 hover:text-gray-900   font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
               {{ $nameFive}} <i class="fa fa-exclamation-circle" ></i>
           </span>
       </a>
   @endif
</div>

