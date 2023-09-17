<?php
    $code = $purchaseItem->code;
    $purchases = App\Models\Purchase::with('purchaseItems')
                                    ->whereHas('purchaseItems',function($query) use($code){
                                        $query->where('code','=',$code);
                                    })->get();
    
?>
<div class="">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700 uppercase text-center font-semibold"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:flex sm:flex-row-reverse"
    >
    <x-slot name="title">
        <span class="px-3 text-center">
            <h3 class="font-semibold"> liste des Achats liées au code du scellé <b class="text-red-600">{{ $code }}</b></h3>
            
           
        </span>
    </x-slot>

    <x-slot name="content">
            <div class="col-md-12 overflow-x-auto w-full">
                    
                <table class="w-full whitespace-nowrap">
                <thead class="text-left font-bold">
                    <tr>
                        <th class="px-6 pt-5 pb-4">Réf/Date</th>                   
                        <th class="px-6 pt-5 pb-4">Producteur</th>
                        <th class="px-6 pt-5 pb-4">Délégué</th>
                        <th class="px-6 pt-5 pb-4">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($purchases as $row)
                    <tr>
                        <td class="border-t w-full px-6 py-4">
                            <div class="flex flex-col">
                                <div class="text-md font-bold">{{ "{$row->reference}" }}</div>
                                <div class="text-md">{{ date_format_fr($row->created_at) }}</div>
                            </div>
                        </td>
                        <td class="border-t w-full px-6 py-4">
                            <div class="flex flex-row">
                                <div class="flex flex-col">
                                    <div class="text-md font-bold">{{$row->farmer->lastname}}</div>
                                    <div class="text-md">{{ $row->farmer->firstname }}</div>
                                    <div class="text-md">{{ $row->farmer->phone }}</div>
                                    @if(auth()->user()->isAdmin())
                                        <div class="py-2">
                                            <hr>
                                        </div>
                                        @if ($row->farmer->agribusiness_id)
                                            <div class="text-md">COOPERATIVE</div>
                                            <div class="text-md">{{ $row->farmer->agribusiness ? $row->farmer->agribusiness->sigle : "" }}</div>
                                        @endif
                                        @if ($row->farmer->buyer_id)
                                            <div class="text-md">ACHETEUR</div>
                                            <div class="text-md">{{ $row->farmer->buyer ? ($row->farmer->buyer->name ?: "{$row->farmer->buyer->lastname} {$row->farmer->buyer->firstname}") : "" }}</div>
                                        @endif
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="border-t w-full px-6 py-4">
                            <div class="flex flex-col">
                                @if($row->user)
                                    <div class="text-md font-bold">{{$row->user->lastname}}</div>
                                    <div class="text-md">{{ $row->user->firstname }}</div>
                                @endif
                            </div>
                        </td>
                        <td class="border-t w-full px-6 py-4">
                            <a href="{{ route('backend.purchases.show', ['purchase' => $row->id,'code'=>$code]) }}" class="flex items-center text-center my-2 mx-1">
                                <span class="inline-block bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">Consulter <i class='fa fa-eye' ></i></span>
                            </a>
                        </td>
                    </tr>
                    @endforeach 
                </tbody>
                </table>
            </div>
    </x-slot>
        <x-slot name="buttons">
            <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto">
                <button class="btn-primary" wire:click="$emit('closeModal')" type="button">
                {{ __('Fermer') }}
                </button>
            </span>
        </x-slot>

    </x-custom-modal>
   
</div>
