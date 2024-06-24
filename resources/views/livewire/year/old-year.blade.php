
<div class="py-5 my-5 mx-4">
            
        <div class="w-full flex justify-center">
            <div class="w-1/5">
                    <ul class="nav nav-pills mb-3 flex flex-col" id="pills-tab" role="tablist">
                        @php
                            $tabs = [
                                'dashbord' => 'Tableau de bord',
                                'purchases' => 'Historique des achats',
                                'depot-ventes' => 'Depôt ventes',
                                'historique-chargements'=> 'Historique des chargements',
                            ];
                        @endphp
                        @foreach ($tabs as $tabKey => $tabLabel)
                            <li class="nav-item" role="presentation">
                                <button class="nav-link block w-full text-left rounded my-2 px-7 py-3 text-xs font-bold uppercase leading-tight transition duration-300 ease-in-out {{ $activeTab === $tabKey ? 'bg-customPrimary-light text-gray-100' : 'bg-zinc-100 text-gray-700' }}"
                                        wire:click="setActiveTab('{{ $tabKey }}')" type="button" role="tab">
                                    {{ $tabLabel }}
                                </button>
                            </li>
                        @endforeach
                    </ul>
            </div>
            <div class="w-4/5"> 
                    <div class="tab-content mx-10 " id="pills-tabContent">
                        <div class="tab-pane fade  mb-3
                            {{ $activeTab === 'dashbord' ? 'show' : '' }}" role="tabpanel">
                            @if($activeTab === 'dashbord')
                                tableau de bord
                            @endif
                        </div>
                        <div class="tab-pane fade mb-3 
                            {{ $activeTab === 'purchases' ? 'show ' : '' }}" role="tabpanel">
                            @if($activeTab === 'purchases')
                               Historique des achats
                            @endif
                        </div>
                        <div class="tab-pane fade mb-3 
                            {{ $activeTab === 'depot-ventes' ? 'show ' : '' }}" role="tabpanel">
                            @if($activeTab === 'depot-ventes')
                               Dépôt ventes
                            @endif
                        </div>
                        <div class="tab-pane fade mb-3 
                            {{ $activeTab === 'historique-chargements' ? 'show ' : '' }}" role="tabpanel">
                            @if($activeTab === 'historique-chargements')
                               Historique des chargements
                            @endif
                        </div>
                        

                    </div>
                    
            </div>
        </div>
    
</div>
