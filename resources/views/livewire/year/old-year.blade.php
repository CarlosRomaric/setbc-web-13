
<div class="py-5 my-5 mx-4">
    <div class="w-full flex justify-center">
        <!-- Sidebar des onglets -->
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
                        <button 
                            class="nav-link block w-full text-left rounded my-2 px-7 py-3 text-xs font-bold uppercase leading-tight transition duration-300 ease-in-out {{ $activeTab === $tabKey ? 'bg-customPrimary-light text-gray-100' : 'bg-zinc-100 text-gray-700' }}"
                            wire:click="setActiveTab('{{ $tabKey }}')" 
                            type="button" 
                            role="tab"
                        >
                            {{ $tabLabel }}
                        </button>
                    </li>
                @endforeach
            </ul>
        </div>
        
        <!-- Contenu des onglets -->
        <div class="w-4/5">
            <div class="tab-content mx-10" id="pills-tabContent">
                
                <!-- Onglet Tableau de bord -->
                <div class="tab-pane fade mb-3 {{ $activeTab === 'dashbord' ? 'show active' : '' }}" role="tabpanel">
                    @if($activeTab === 'dashbord')
                        <div class="bg-white p-6 rounded-lg shadow">
                            <h3 class="text-xl font-bold text-gray-800 mb-4">Tableau de bord</h3>
                            <p class="text-gray-600">Statistiques et indicateurs clés ici...</p>
                        </div>
                    @endif
                </div>
                
                <!-- Onglet Historique des achats -->
                <div class="tab-pane fade mb-3 {{ $activeTab === 'purchases' ? 'show active' : '' }}" role="tabpanel">
                    @if($activeTab === 'purchases')
                        @livewire('year.purchase-table', ['year' => $year])
                    @endif
                </div>
                
                <!-- Onglet Dépôt ventes -->
                <div class="tab-pane fade mb-3 {{ $activeTab === 'depot-ventes' ? 'show active' : '' }}" role="tabpanel">
                    @if($activeTab === 'depot-ventes')
                        @livewire('year.depot-vente-table', ['year' => $year])
                    @endif
                </div>
                
                <!-- Onglet Historique des chargements -->
                <div class="tab-pane fade mb-3 {{ $activeTab === 'historique-chargements' ? 'show active' : '' }}" role="tabpanel">
                    @if($activeTab === 'historique-chargements')
                        @livewire('year.chargement-table', ['year' => $year])
                    @endif
                </div>
                
            </div>
        </div>
    </div>
</div>
