# Plan de Mise en Œuvre - Recherche Multi-Critère pour PurchaseTable

**Date :** 24 mars 2026  
**Composant cible :** `app/Http/Livewire/Year/PurchaseTable.php`  
**Statut :** En attente d'application

---

## 🎯 OBJECTIF

Transformer le composant `PurchaseTable.php` pour intégrer une interface de recherche multi-critère avancée similaire à celle implémentée pour `ChargementTable`, avec :

- Filtres par date (début/fin)
- Filtre par type d'achat (VENTE DIRECTE, DÉPÔT VENTE, etc.)
- Filtre par spéculation
- Filtre par statut de paiement
- Bouton Exporter avec effet hover
- Recherche textuelle avancée

---

## 📁 FICHIERS À MODIFIER/CRÉER

### 1. `app/Http/Livewire/Year/PurchaseTable.php`

**Modifications à apporter :**

#### a) Ajouter les propriétés publiques pour les filtres

```php
// Propriétés pour les filtres multi-critères
public $startDate;
public $endDate;
public $selectedTypePurchase = 'TOUT';
public $speculationFilter;
public $paymentStatusFilter;
public $searchText;

// Listeners pour rafraîchissement
protected $listeners = ['refreshList' => '$refresh'];
```

#### b) Modifier la méthode `query()` pour appliquer les filtres

```php
public function query(): Builder
{
    $query = Purchase::query()
        ->with('user', 'farmer', 'purchaseItems', 'year')
        ->where('year_id', $this->year->id)
        ->latest('created_at');
    
    // Appliquer filtre date de début
    if ($this->startDate) {
        $query->whereDate('created_at', '>=', $this->startDate);
    }
    
    // Appliquer filtre date de fin
    if ($this->endDate) {
        $query->whereDate('created_at', '<=', $this->endDate);
    }
    
    // Appliquer filtre type d'achat
    $this->applyTypePurchaseFilter($query);
    
    // Appliquer recherche textuelle
    $this->applySearchFilters($query);
    
    return $query;
}
```

#### c) Ajouter la méthode `applyTypePurchaseFilter($query)`

```php
/**
 * Applique le filtre par type d'achat
 */
private function applyTypePurchaseFilter($query)
{
    if ($this->selectedTypePurchase === 'TOUT') {
        return;
    }
    
    if ($this->selectedTypePurchase === 'VENTE DIRECTE') {
        $query->whereDoesntHave('depotventes');
    }
    
    if ($this->selectedTypePurchase === 'DEPOT VENTE') {
        $query->whereHas('depotventes');
    }
    
    if ($this->selectedTypePurchase === 'PAIEMENT EN ATTENTE') {
        $query->where('status', 'IMPAYE');
    }
    
    if ($this->selectedTypePurchase === 'PAIEMENT EFFECTUÉ') {
        $query->where('status', 'PAYE');
    }
    
    if ($this->selectedTypePurchase === 'PAIEMENT NON EFFECTUÉ') {
        $query->whereNull('status');
    }
}
```

#### d) Ajouter/Mettre à jour la méthode `applySearchFilters($query)`

```php
/**
 * Applique les filtres de recherche textuelle
 */
private function applySearchFilters($query)
{
    if (!$this->searchText) {
        return;
    }
    
    $search = $this->searchText;
    $phoneSearch = preg_replace('/[^0-9]/', '', $search);
    
    $query->where(function($q) use ($search, $phoneSearch) {
        $q->where('reference', 'like', "%{$search}%")
          ->orWhereHas('farmer', function($subQ) use ($search, $phoneSearch) {
              $subQ->where('lastname', 'like', "%{$search}%")
                   ->orWhere('firstname', 'like', "%{$search}%")
                   ->orWhereRaw("phone LIKE ?", ["{$phoneSearch}%"]);
          })
          ->orWhereHas('user', function($subQ) use ($search) {
              $subQ->where('lastname', 'like', "%{$search}%")
                   ->orWhere('firstname', 'like', "%{$search}%");
          });
    });
}
```

---

### 2. `resources/views/livewire/year/purchase-table.blade.php` (NOUVEAU FICHIER)

**Contenu complet :**

```blade
<div class="w-full">
    <!-- Section Filtres Multi-Critères -->
    <div class="flex flex-col md:flex-row mb-5 gap-4">
        
        <!-- Filtre Date de début -->
        <div class="w-full md:w-1/4">
            <label for="startDate" class="block text-sm font-semibold text-gray-700 mb-1">
                Date de début
            </label>
            <input 
                type="date" 
                id="startDate"
                wire:model.live="startDate" 
                class="w-full rounded border-gray-300 focus:border-primary focus:ring focus:ring-primary-light"
            />
        </div>
        
        <!-- Filtre Date de fin -->
        <div class="w-full md:w-1/4">
            <label for="endDate" class="block text-sm font-semibold text-gray-700 mb-1">
                Date de fin
            </label>
            <input 
                type="date" 
                id="endDate"
                wire:model.live="endDate" 
                class="w-full rounded border-gray-300 focus:border-primary focus:ring focus:ring-primary-light"
            />
        </div>
        
        <!-- Filtre Type d'achat -->
        <div class="w-full md:w-1/4">
            <label for="selectedTypePurchase" class="block text-sm font-semibold text-gray-700 mb-1">
                Type d'achat
            </label>
            <select 
                id="selectedTypePurchase"
                wire:model.live="selectedTypePurchase"
                class="w-full rounded border-gray-300 focus:border-primary focus:ring focus:ring-primary-light"
            >
                <option value="TOUT">TOUT</option>
                <option value="VENTE DIRECTE">VENTE DIRECTE</option>
                <option value="DEPOT VENTE">DÉPÔT VENTE</option>
                <option value="PAIEMENT EN ATTENTE">PAIEMENT EN ATTENTE</option>
                <option value="PAIEMENT EFFECTUÉ">PAIEMENT EFFECTUÉ</option>
                <option value="PAIEMENT NON EFFECTUÉ">PAIEMENT NON EFFECTUÉ</option>
            </select>
        </div>
        
        <!-- Bouton Exporter -->
        <div class="w-full md:w-auto mt-7">
            <button 
                wire:click="exportSelected"
                wire:loading.attr="disabled"
                class="flex items-center"
            >
                <span class="bg-white btn-primary hover:bg-gray-100 hover:border-primary hover:border-2 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                    <i class="fas fa-file-excel mr-2"></i> Exporter
                </span>
            </button>
        </div>
    </div>

    <!-- Indicateur de chargement -->
    <div wire:loading class="fixed inset-0 bg-gray-500 bg-opacity-50 flex items-center justify-center z-50">
        <div class="bg-white p-6 rounded-lg shadow-xl">
            <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-primary mx-auto"></div>
            <p class="mt-4 text-gray-700 font-semibold">Chargement en cours...</p>
        </div>
    </div>
</div>
```

---

### 3. `resources/views/livewire/year/old-year.blade.php`

**Modifications à apporter :**

Remplacer le contenu actuel par :

```blade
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
```

---

## 🔧 MÉTHODES EXISTANTES À CONSERVER

### `exportSelected()` - Déjà implémentée
```php
public function exportSelected()
{
    $queryPurchase = [
        'userId' => auth()->user()->id,
        'year_id' => $this->year->id,
        'purchase_type' => $this->selectedTypePurchase,
        'user_id' => auth()->user()->id,
    ];

    if (!is_null(session()->get('agribusiness_id'))) {
        $queryPurchase['agribusiness_id'] = session()->get('agribusiness_id');
    }

    $this->emit('openModal', 'year.purchase-excel', ['queryPurchase' => $queryPurchase]);
}
```

### `columns()` - Déjà implémentée (à conserver)

---

## 🎨 STYLE CSS POUR LE BOUTON EXPORTER

Le bouton Exporter doit utiliser les classes suivantes pour l'effet hover :

```html
<button wire:click="exportSelected">
    <span class="bg-white btn-primary hover:bg-gray-100 hover:border-primary hover:border-2 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
        <i class="fas fa-file-excel"></i> Exporter
    </span>
</button>
```

**Classes importantes :**
- `hover:border-primary` - Bordure bleue au survol
- `hover:border-2` - Épaisseur de 2px au survol
- `hover:bg-gray-100` - Fond gris clair au survol

---

## ✅ CHECKLIST DE VALIDATION

Avant de considérer l'implémentation comme terminée, vérifier :

- [ ] Les filtres date de début/fin fonctionnent correctement
- [ ] Le filtre type d'achat filtre correctement les transactions
- [ ] La recherche textuelle recherche dans tous les champs (référence, producteur, délégué, etc.)
- [ ] Le bouton Exporter ouvre la modale Excel correctement
- [ ] Le bouton Exporter a l'effet hover:outline (bordure bleue au survol)
- [ ] Le tableau se rafraîchit automatiquement lors du changement des filtres (wire:model.live)
- [ ] L'intégration dans `old-year.blade.php` est fonctionnelle
- [ ] Tous les onglets (dashboard, purchases, depot-ventes, historique-chargements) s'affichent correctement
- [ ] Les permissions Gate sont respectées pour les actions
- [ ] Les tests existants ne sont pas cassés

---

## 📝 NOTES TECHNIQUES

### Wire:model.live vs Wire:model.lazy
- Utiliser `wire:model.live` pour les filtres select et date pour un rafraîchissement immédiat
- Utiliser `wire:model.lazy` pour la recherche textuelle si besoin de réduire les requêtes

### Performance
- Indexer les colonnes fréquemment filtrées dans la base de données
- Utiliser `when()` pour appliquer les filtres conditionnellement
- Éviter les N+1 queries avec `with()` pour les relations

### Compatibilité
- Vérifier la compatibilité avec Livewire v2.x
- S'assurer que les listeners sont correctement déclarés

---

## 🔄 ÉTAPES D'APPLICATION

1. **Sauvegarder** les fichiers originaux
2. **Modifier** `PurchaseTable.php` avec les nouvelles propriétés et méthodes
3. **Créer** `purchase-table.blade.php` avec l'interface de filtres
4. **Mettre à jour** `old-year.blade.php` pour intégrer les tableaux
5. **Tester** chaque filtre individuellement
6. **Vérifier** l'export Excel fonctionne toujours
7. **Valider** l'effet hover sur le bouton Exporter

---

## 📚 RÉFÉRENCES

- Composants similaires : `ChargementTable.php`, `DepotVenteTable.php`
- Documentation Livewire Tables : https://livewiretables.com
- Tailwind CSS Forms : https://github.com/tailwindlabs/tailwindcss-forms
