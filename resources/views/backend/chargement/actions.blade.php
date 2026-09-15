<div class="flex flex-row">
    @php
           $disableButton = $row->user_id != $currentUser->id;
    @endphp
    @if(isset($linkTwo) && !empty($linkTwo))
        <a href="{{$linkTwo}}" class="flex items-center mx-1 my-2 text-center">
            <span class="inline-block px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none btn-green hover:bg-gray-100 focus:shadow-outline">{!! $nameTwo !!} <i class="fa fa-eye" ></i></span>
        </a>
    @endif
    @if(isset($linkSix) && !empty($linkSix))
        <a href="{{ $linkSix }}" class="flex items-center mx-1 my-2 text-center">
            <span class="inline-block px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none btn-green hover:bg-gray-100 focus:shadow-outline">{{ $nameSix }} <i class="fa fa-list" ></i></span>
        </a>
    @endif
    @if(isset($nameThree) && !empty($nameThree))
        <a class="flex items-center mx-1 my-2 text-center" onclick="Livewire.emit('openModal', 'chargement.transfert-chargement', {{ json_encode(['chargement' => $row->id]) }})">
            <span class="px-4 py-2 mx-1 font-semibold text-gray-800 border border-gray-400 rounded shadow outline-none cursor-pointer btn-green hover:bg-gray-100 focus:shadow-outline">
                {{ $nameThree }} <i class="fa fa-send-o" ></i>
            </span>
        </a>
    @endif
    @if(isset($nameOne) && !empty($nameOne))

        @if($nameOne !== "Modifier")
            <a href="javascript::()"  onclick="sweet_confirm('Etes vous sur de vouloir changer le statut?','{{ isset($linkOne) ? $linkOne : ''}}', '{{$user->id}}')"  class="flex items-center mx-1 my-2 text-center">
                <span class="inline-block px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none cursor-pointer btn-green hover:bg-gray-100 focus:shadow-outline">{!! $nameOne !!}</span>
            </a>
        @else
            @if($disableButton)
            {{-- Bouton désactivé pour les utilisateurs qui n'ont pas créé le chargement --}}
                <span class="flex items-center mx-1 my-2 text-center opacity-50 cursor-not-allowed">
                    <span class="px-4 py-2 mx-1 font-semibold text-gray-100 bg-gray-100 border border-gray-300 rounded shadow btn-green">
                        {{ $nameOne }} <i class="fa fa-edit"></i>
                    </span>
                </span>
            @else
             {{-- Bouton actif uniquement pour le créateur du chargement --}}
            <a class="flex items-center mx-1 my-2 text-center" onclick="Livewire.emit('openModal', 'chargement.edit-chargement', {{ json_encode(['chargement' => $row->id]) }})">
                <span class="px-4 py-2 mx-1 font-semibold text-gray-800 border border-gray-400 rounded shadow outline-none cursor-pointer btn-green hover:bg-gray-100 focus:shadow-outline">
                    {{ $nameOne }} <i class="fa fa-edit" ></i>
                </span>
            </a>
            @endif
        @endif
    @endif
    @if(isset($nameFour) && !empty($nameFour))

            <!-- <a href="javascript::()"  onclick="sweet_destroy_confirm('Etes vous sur de vouloir Supprimer le chargement ? ','{{ isset($linkFour) ? $linkFour : '' }}', '{{ $row->id}}')"  class="flex items-center mx-1 my-2 text-center">
                <span class="inline-block px-4 py-2 mx-1 font-semibold text-gray-800 bg-white border border-gray-400 rounded shadow outline-none cursor-pointer btn-green hover:bg-gray-100 focus:shadow-outline">
                    {!! $nameFour !!}
                    <i class="fa fa-trash" ></i>
                </span>
            </a> -->
             @if($disableButton)
            {{-- Bouton désactivé pour les utilisateurs qui n'ont pas créé le chargement --}}


                 <span class="flex items-center mx-1 my-2 text-center opacity-50 cursor-not-allowed">
                    <span class="px-4 py-2 mx-1 font-semibold text-gray-100 bg-gray-100 border border-gray-300 rounded shadow btn-red hover:bg-gray-100 hover:text-gray-900 focus:shadow-outline">
                        {{ $nameFour }} <i class="fa fa-trash" ></i>
                    </span>
                </span>

            @else
                {{-- Bouton actif uniquement pour le créateur du chargement --}}
                 <a class="flex items-center mx-1 my-2 text-center" onclick="Livewire.emit('openModal', 'chargement.delete-chargement', {{ json_encode(['chargement' => $row->id]) }})">
                    <span class="inline-block px-4 py-2 mx-1 font-semibold border border-gray-400 rounded shadow outline-none cursor-pointer btn-red hover:bg-gray-100 hover:text-gray-900 focus:shadow-outline">
                        {{ $nameFour }} <i class="fa fa-trash" ></i>
                    </span>
                </a>
            @endif
    @endif
    @if(isset($nameFive) && !empty($nameFive))
        @if($disableButton)
            {{-- Bouton désactivé pour les utilisateurs qui n'ont pas créé le chargement --}}
                <span class="flex items-center mx-1 my-2 text-center opacity-50 cursor-not-allowed">
                    <span class="px-4 py-2 mx-1 font-semibold text-gray-100 bg-gray-100 border border-gray-300 rounded shadow btn-green">
                        {{ $nameFive }} <i class="fa fa-exclamation-circle"></i>
                    </span>
                </span>
            @else
             {{-- Bouton actif uniquement pour le créateur du chargement --}}

            <a class="flex items-center mx-1 my-2 text-center" onclick="Livewire.emit('openModal', '{{ $linkFive }}', {{ json_encode(['chargementId' => $row->id]) }})">
                <span class="inline-block px-4 py-2 mx-1 font-semibold border border-gray-400 rounded shadow outline-none cursor-pointer btn-green hover:bg-gray-100 hover:text-gray-900 focus:shadow-outline">
                    {{ $nameFive}} <i class="fa fa-exclamation-circle" ></i>
                </span>
            </a>
        @endif



   @endif
</div>

