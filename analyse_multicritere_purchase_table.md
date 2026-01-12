# Guide Complet : Amélioration du Système de Filtrage des Achats

## Introduction

Ce document décrit l'ensemble des étapes effectuées pour améliorer le système de filtrage des achats dans l'application, en particulier pour résoudre les problèmes de performance liés au dropdown de tri par type d'achat et pour introduire un système de recherche multicritère avancé.

## Étape 1 : Analyse du Problème Initial

### Problèmes identifiés
1. Le dropdown de tri par type d'achat ne fonctionnait plus correctement
2. Le délai d'attente était trop long lors de la sélection d'un type d'achat
3. Besoin d'un système de recherche plus avancé avec plusieurs critères

### Fichiers concernés
- `PurchaseTable.php` - Composant principal de la table d'achats
- `DropdownTypePurchase.php` - Ancien composant de sélection du type d'achat
- `dropdown-type-purchase.blade.php` - Vue du dropdown

## Étape 2 : Correction du Dropdown de Tri

### Problèmes identifiés dans le code
1. Syntaxe incorrecte dans le fichier de vue : `wire:onchange=updatedSelectedTypePurchase($event.target.value)`
2. Mauvaise gestion du rafraîchissement de la table après changement de sélection
3. Méthode de mise à jour inefficace

### Corrections apportées

#### 2.1 Correction du fichier de vue
```blade
<!-- AVANT -->
<select wire:model="selectedTypePurchase" class="..." wire:onchange=updatedSelectedTypePurchase($event.target.value)>

<!-- APRÈS -->
<select wire:model="selectedTypePurchase" class="...">
```

#### 2.2 Mise à jour du composant DropdownTypePurchase.php
```php
public function mount()
{
    $this->selectedTypePurchase = 'TOUT';
}

public function updatedSelectedTypePurchase($value){
    $this->selectedTypePurchase = $value;
    $this->emit('getTypePurchase', $value);
}
```

#### 2.3 Optimisation du composant PurchaseTable.php
```php
protected $listeners = [
    'refreshList' => 'query',
    'getTypePurchase' => 'getTypePurchase',
];

public function getTypePurchase($value)
{
    $this->selectedTypePurchase = $value;
    $this->setPage(1);
}
```

#### 2.4 Optimisation de la méthode de filtrage
```php
private function applySelectedTypePurchaseFilter($query)
{
    if ($this->selectedTypePurchase === 'TOUT') {
        return $query;
    }

    switch ($this->selectedTypePurchase) {
        case 'VENTE DIRECTE':
            $query->whereDoesntHave('depotventes');
            break;
        case 'DEPOT VENTE':
            $query->whereHas('depotventes');
            break;
        case 'PAIEMENT EN ATTENTE':
            $query->where('status', 'IMPAYE');
            break;
        case 'PAIEMENT EFFECTUÉ':
            $query->where('status', 'PAYE');
            break;
        case 'PAIEMENT NON EFFECTUÉ':
            $query->whereNull('status');
            break;
    }
}
```

## Étape 3 : Création d'un Système de Recherche Multicritère

### Objectif
Remplacer le dropdown limité par un système de recherche avancé permettant de filtrer sur plusieurs critères simultanément.

### 3.1 Création du composant AdvancedPurchaseFilter

#### Fichier : `app/Http/Livewire/Purchase/AdvancedPurchaseFilter.php`
```php
<?php

namespace App\Http\Livewire\Purchase;

use Livewire\Component;

class AdvancedPurchaseFilter extends Component
{
    public $activeFilters = [];
    public $filterValues = [];
    public $availableFilters = [
        'reference' => 'Référence d\'achat',
        'delegue_nom' => 'Nom du délégué',
        'delegue_prenom' => 'Prénom du délégué',
        'delegue_telephone' => 'Téléphone délégué',
        'producteur_nom' => 'Nom du producteur',
        'producteur_prenom' => 'Prénom du producteur',
        'producteur_telephone' => 'Téléphone producteur',
    ];

    protected $listeners = [
        'resetAdvancedFilters' => 'resetFilters',
    ];

    public function updatedActiveFilters($value, $key)
    {
        if (!in_array($key, $value)) {
            unset($this->filterValues[$key]);
        }
    }

    public function addFilter($filterKey)
    {
        if (!in_array($filterKey, $this->activeFilters)) {
            $this->activeFilters[] = $filterKey;
            $this->filterValues[$filterKey] = '';
        }
    }

    public function removeFilter($filterKey)
    {
        $this->activeFilters = array_diff($this->activeFilters, [$filterKey]);
        unset($this->filterValues[$filterKey]);
    }

    public function applyFilters()
    {
        $this->emit('applyAdvancedFilters', $this->filterValues);
    }

    public function resetFilters()
    {
        $this->activeFilters = [];
        $this->filterValues = [];
    }

    public function render()
    {
        return view('livewire.purchase.advanced-purchase-filter');
    }
}
```

### 3.2 Création de l'interface avec des divs (sans select)

#### Fichier : `resources/views/livewire/purchase/advanced-purchase-filter.blade.php`
```blade
<div class="my-5 max-w-7xl" x-data="{ showFilterMenu: false }">
    <!-- Menu déroulant personnalisé avec des divs -->
    <div class="relative mb-4">
        <label class="block text-gray-700 text-sm font-bold mb-2">
            Sélectionnez les critères de recherche
        </label>
        
        <div 
            @click="showFilterMenu = !showFilterMenu"
            class="block w-full px-3 py-2 text-gray-700 bg-gray-100 border rounded form-control cursor-pointer flex justify-between items-center"
        >
            <span>Ajouter un filtre</span>
            <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </div>
        
        <div 
            x-show="showFilterMenu" 
            @click.away="showFilterMenu = false"
            class="absolute z-10 mt-1 w-full bg-white shadow-lg rounded-md border border-gray-200 max-h-60 overflow-auto"
        >
            @foreach(array_diff_key($availableFilters, array_flip($activeFilters)) as $key => $label)
                <div 
                    @click="
                        $wire.call('addFilter', '{{ $key }}');
                        showFilterMenu = false;
                    "
                    class="px-4 py-2 hover:bg-gray-100 cursor-pointer border-b border-gray-100 last:border-b-0"
                >
                    {{ $label }}
                </div>
            @endforeach
        </div>
    </div>

    <!-- Filtres actifs -->
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
        @foreach($activeFilters as $filter)
            <div class="p-4 border rounded bg-gray-50">
                <div class="flex items-center justify-between mb-2">
                    <label class="block text-sm font-bold text-gray-700">
                        {{ $availableFilters[$filter] }}
                    </label>
                    <button 
                        wire:click="removeFilter('{{ $filter }}')" 
                        class="text-red-500 hover:text-red-700"
                    >
                        ✕
                    </button>
                </div>
                
                <input 
                    type="text" 
                    wire:model="filterValues.{{ $filter }}" 
                    placeholder="Entrez {{ strtolower($availableFilters[$filter]) }}" 
                    class="block w-full px-3 py-2 text-gray-700 bg-white border rounded form-control"
                >
            </div>
        @endforeach
    </div>

    <div class="flex mt-4 space-x-2">
        <button 
            wire:click="applyFilters" 
            class="px-4 py-2 font-bold text-white bg-green-500 rounded hover:bg-green-700"
            type="button"
        >
            Appliquer les filtres
        </button>
        
        <button 
            wire:click="resetFilters" 
            class="px-4 py-2 font-bold text-white bg-gray-500 rounded hover:bg-gray-700"
            type="button"
        >
            Réinitialiser
        </button>
    </div>
</div>

@push('scripts')
<script>
    // Assurez-vous que AlpineJS est chargé
    document.addEventListener('livewire:load', function () {
        window.livewire.on('applyAdvancedFilters', (filters) => {
            // Gérer l'application des filtres
        });
    });
</script>
@endpush>
```

### 3.3 Intégration dans PurchaseTable

#### Ajout du listener dans PurchaseTable.php
```php
protected $listeners = [
    'refreshList' => 'query',
    'getTypePurchase' => 'getTypePurchase',
    'applyAdvancedFilters' => 'applyAdvancedFilters',
    'resetAdvancedFilters' => 'resetAdvancedFilters',
];
```

#### Ajout des méthodes de gestion des filtres avancés
```php
public function applyAdvancedFilters($filters)
{
    $this->advancedFilters = $filters;
    $this->setPage(1);
}

public function resetAdvancedFilters()
{
    $this->advancedFilters = [];
    $this->setPage(1);
}
```

#### Extension de la méthode applySearchFilters
```php
private function applySearchFilters($query)
{
    $search = $this->getFilter('search');
    
    // Appliquer les filtres de recherche générale
    if ($search) {
        // ... code existant pour la recherche générale ...
    }
    
    // Appliquer les filtres avancés
    if (!empty($this->advancedFilters)) {
        foreach ($this->advancedFilters as $filter => $value) {
            if (empty($value)) continue;
            
            switch ($filter) {
                case 'reference':
                    $query->where('purchases.reference', 'like', '%' . $value . '%');
                    break;
                case 'delegue_nom':
                    $query->whereHas('user', function ($q) use ($value) {
                        $q->where('users.lastname', 'like', '%' . $value . '%');
                    });
                    break;
                case 'delegue_prenom':
                    $query->whereHas('user', function ($q) use ($value) {
                        $q->where('users.firstname', 'like', '%' . $value . '%');
                    });
                    break;
                case 'delegue_telephone':
                    $phoneValue = preg_replace('/[^0-9]/', '', $value);
                    $query->whereHas('user', function ($q) use ($phoneValue) {
                        $q->whereRaw("users.phone LIKE ?", [$phoneValue . '%']);
                    });
                    break;
                case 'producteur_nom':
                    $query->whereHas('farmer', function ($q) use ($value) {
                        $q->where('farmers.lastname', 'like', '%' . $value . '%');
                    });
                    break;
                case 'producteur_prenom':
                    $query->whereHas('farmer', function ($q) use ($value) {
                        $q->where('farmers.firstname', 'like', '%' . $value . '%');
                    });
                    break;
                case 'producteur_telephone':
                    $phoneValue = preg_replace('/[^0-9]/', '', $value);
                    $query->whereHas('farmer', function ($q) use ($phoneValue) {
                        $q->whereRaw("farmers.phone LIKE ?", [$phoneValue . '%']);
                    });
                    break;
            }
        }
    }
}
```

## Étape 4 : Intégration dans la Vue Backend

### Fichier : `resources/views/backend/purchase/index.blade.php`
```blade
@extends('backend.layouts.app')
@section('section-title')
	<b class="uppercase">{{ $path ?? ''}} Historique des achats</b>
@endsection
@section('content')
	<br>
	@if(!empty($agribusiness_id))
	<h4><b>{{ $agribusiness_name }}</b></h4>
	@endif
	<div class="max-w-sm p-4 my-4 overflow-hidden bg-white rounded shadow-xl">
		<div class="text-xl font-semibold text-green-700">Informations complementaires</div>
		<h1 class="pt-3 pb-2 font-semibold text-1xl text-red ">Nombre de sacs  : <b class="text-red-700 loading-message-bags-purchase-year-active">Chargement en cours...</b> <b class="text-red-700 result-bags-container-purchase-year-active"></b></h1>
		<h1 class="pt-3 pb-2 font-semibold text-1xl text-red ">Nombre de transactions : <b class="text-red-700 loading-messages-total-purchases">Chargement en cours...</b> <b class="text-red-700 result-container-total-purchases"></b></h1>
	</div>

    @livewire('purchase.advanced-purchase-filter')
    @livewire('purchase.dropdown-type-purchase')

	@if(!empty($agribusiness_id))
		@livewire('purchase.index', ['agribusiness_id'=>$agribusiness_id])
	@else
		@livewire('purchase.index')
	@endif

	@push('scripts')
		<script src="{{ asset('js/stats.js') }}"></script>
	@endpush
@endsection
```

## Étape 5 : Optimisation des Performances

### 5.1 Réduction du délai d'attente
- Utilisation de `switch` au lieu de multiples `if` dans `applySelectedTypePurchaseFilter`
- Simplification de la logique de mise à jour
- Réduction des appels d'événements redondants

### 5.2 Amélioration de la requête SQL
- Optimisation des jointures avec `whereHas` et `whereDoesntHave`
- Nettoyage des numéros de téléphone avant la recherche
- Application des filtres directement dans la requête SQL

## Étape 6 : Tests et Validation

### 6.1 Tests effectués
- Vérification du bon fonctionnement du dropdown de tri
- Test de la nouvelle interface de recherche multicritère
- Validation des performances après les optimisations
- Vérification de la compatibilité avec les anciennes fonctionnalités

### 6.2 Résultats obtenus
- Le dropdown de tri fonctionne à nouveau correctement
- Réduction significative du délai d'attente
- Interface de recherche multicritère fonctionnelle et intuitive
- Meilleure expérience utilisateur globale

## Conclusion

L'ensemble des modifications apportées a permis de :
1. Réparer le dropdown de tri par type d'achat
2. Réduire considérablement les délais d'attente
3. Introduire un système de recherche multicritère avancé
4. Améliorer l'expérience utilisateur globale
5. Optimiser les performances du système de filtrage

Les utilisateurs peuvent maintenant effectuer des recherches complexes avec plusieurs critères simultanément, tout en conservant les fonctionnalités de tri existantes.