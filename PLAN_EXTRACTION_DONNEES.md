# Plan d'action: Ajout de l'onglet Extraction des données

## Objectif
Ajouter un nouvel onglet "Extraction des données" dans la page `/developer` pour extraire les achats (depot-vente) avec les filtres suivants:
- Par délégation régionale
- Par campagne
- Statut de paiement (payé/non payé)

---

## Étape 1: Création de la route et du controller

### 1.1 Ajouter la route dans `routes/web.php`

**Fichier:** `routes/web.php`

**Action:** Ajouter dans le groupe `Route::middleware(['auth', 'web'])->group(...)` aux alentours de la ligne 484:

```php
// Data Extraction
Route::get('/developer/data-extraction', [\App\Http\Controllers\DeveloperDataExtractionController::class, 'index'])->name('developer.data-extraction.index');
Route::post('/developer/data-extraction/export', [\App\Http\Controllers\DeveloperDataExtractionController::class, 'export'])->name('developer.data-extraction.export');
Route::get('/developer/data-extraction/download/{filename}', [\App\Http\Controllers\DeveloperDataExtractionController::class, 'download'])->name('developer.data-extraction.download');
```

---

## Étape 2: Création du Controller

### 2.1 Créer le fichier `app/Http/Controllers/DeveloperDataExtractionController.php`

**Colonnes à extraire pour les achats depot-vente:**

```php
// Données Purchase
- reference (Référence achat)
- setbc_reference (Référence SETBC)
- date_paiement (Date de paiement)
- amount_push (Montant PUSH)
- cash_amount (Montant espèces)
- total_weight (Poids total)
- status (Statut)
- date_achat (created_at)

// Données Farmer (via Purchase)
- nom complet du producteur
- numéro téléphone
- numéro carte producteur
- delegation (via farmer.delegation)

// Données DepotVente
- due_date (Date échéance)
- status (Statut depot-vente)

// Données Agribusiness (via DepotVente)
- nom de l'agribusiness

// Données Year/Campagne
- name (Nom de la campagne)
- type (Type de campagne)
```

**Méthodes du controller:**

1. **`index()`** - Affiche la page avec le formulaire de filtrage
   - Récupère toutes les délégations
   - Récupère toutes les campagnes (Years)
   - Retourne la vue `developer.data-extraction.index`

2. **`export(Request $request)`** - Traite l'export
   - Valide les inputs (delegation_id, year_id, payment_status)
   - Construit la requête avec les filtres
   - Génère le fichier CSV/Excel
   - Stocke dans `storage/app/exports/`
   - Retourne le nom du fichier pour téléchargement

3. **`download($filename)`** - Télécharge le fichier généré
   - Vérifie que le fichier existe
   - Retourne la réponse de téléchargement
   - Supprime le fichier après téléchargement (optionnel)

**Logique de filtrage:**

```php
$query = Purchase::query()
    ->with(['farmer', 'depotventes.agribusiness', 'year'])
    ->has('depotventes'); // Uniquement les achats avec depot-vente

// Filtre par délégation
if ($request->delegation_id) {
    $query->whereHas('farmer', function($q) use ($request) {
        $q->where('delegation', function($sub) use ($request) {
            $sub->select('delegation_name')
                ->from('delegations')
                ->where('id', $request->delegation_id);
        });
    });
}

// Filtre par campagne
if ($request->year_id) {
    $query->where('year_id', $request->year_id);
}

// Filtre statut de paiement
if ($request->payment_status === 'paid') {
    $query->whereNotNull('date_paiement');
} elseif ($request->payment_status === 'unpaid') {
    $query->whereNull('date_paiement');
}
```

---

## Étape 3: Création de la Vue

### 3.1 Créer le dossier `resources/views/developer/data-extraction/`

### 3.2 Créer le fichier `resources/views/developer/data-extraction/index.blade.php`

**Structure de la page:**

```blade
@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row">
        <div class="col-md-12">
            <h1>Extraction des Données Depot-Vente</h1>
            
            <!-- Formulaire de filtrage -->
            <div class="card">
                <div class="card-header">
                    <h5>Filtres d'extraction</h5>
                </div>
                <div class="card-body">
                    <form id="extractionForm" action="{{ route('developer.data-extraction.export') }}" method="POST">
                        @csrf
                        
                        <!-- Filtre: Délégation -->
                        <div class="form-group">
                            <label for="delegation_id">Délégation Régionale</label>
                            <select name="delegation_id" id="delegation_id" class="form-control">
                                <option value="">Toutes les délégations</option>
                                @foreach($delegations as $delegation)
                                    <option value="{{ $delegation->id }}">{{ $delegation->delegation_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        
                        <!-- Filtre: Campagne -->
                        <div class="form-group">
                            <label for="year_id">Campagne</label>
                            <select name="year_id" id="year_id" class="form-control">
                                <option value="">Toutes les campagnes</option>
                                @foreach($years as $year)
                                    <option value="{{ $year->id }}">{{ $year->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        
                        <!-- Filtre: Statut de paiement -->
                        <div class="form-group">
                            <label for="payment_status">Statut de paiement</label>
                            <select name="payment_status" id="payment_status" class="form-control">
                                <option value="">Tous</option>
                                <option value="paid">Payé</option>
                                <option value="unpaid">Non payé</option>
                            </select>
                        </div>
                        
                        <!-- Format d'export -->
                        <div class="form-group">
                            <label for="export_format">Format d'export</label>
                            <select name="export_format" id="export_format" class="form-control">
                                <option value="csv">CSV</option>
                                <option value="xlsx">Excel (XLSX)</option>
                            </select>
                        </div>
                        
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-download"></i> Exporter
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- Historique des exports (optionnel) -->
            <div class="card mt-4">
                <div class="card-header">
                    <h5>Derniers exports</h5>
                </div>
                <div class="card-body">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Filtres</th>
                                <th>Format</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="exportsHistory">
                            <!-- Rempli via JS -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
// Gestion de l'export AJAX
$('#extractionForm').on('submit', function(e) {
    e.preventDefault();
    
    // Afficher un indicateur de chargement
    // Envoyer la requête AJAX
    // Au succès, proposer le téléchargement
});
</script>
@endpush
```

---

## Étape 4: Intégration dans la page /developer

### 4.1 Modifier `resources/views/developer/index.blade.php`

**Option A - Ajouter un onglet de navigation (Recommandé)**

La page actuelle n'utilise pas de système d'onglets mais plutôt des cartes. Ajouter une nouvelle carte dans la grille "Specialized Tool Cards" (ligne ~348):

```blade
<div class="col-md-4 mb-4">
    <div class="card tool-card h-100">
        <div class="card-body text-center">
            <i class="fas fa-file-export fa-3x text-info mb-3"></i>
            <h5 class="card-title">Extraction des données</h5>
            <p class="card-text text-muted">Extraire les achats depot-vente par délégation, campagne et statut de paiement</p>
            <a href="{{ route('developer.data-extraction.index') }}" class="btn btn-info btn-sm">
                <i class="fas fa-arrow-right"></i> Accéder
            </a>
        </div>
    </div>
</div>
```

**Option B - Ajouter dans les Quick Links**

Ajouter un lien dans la section "Quick Links" (ligne ~478):

```blade
<a href="{{ route('developer.data-extraction.index') }}" class="btn btn-outline-info btn-sm m-1">
    <i class="fas fa-file-export"></i> Extraction des données
</a>
```

---

## Étape 5: Authorization

### 5.1 Vérifier la gate dans `app/Providers/AuthServiceProvider.php`

Le controller existant utilise `$this->authorize('viewDeveloper')`. 

**Option 1:** Utiliser la même authorization (plus simple)

**Option 2:** Créer une nouvelle gate si besoin de permissions plus fines:

```php
// Dans boot() method
Gate::define('exportDeveloperData', function ($user) {
    return $user->roles()->where('name', 'developer')->exists() 
        || $user->hasPermissionTo('export-data');
});
```

---

## Étape 6: Tests et Validation

### 6.1 Tests manuels

- [ ] Accéder à `/developer` et vérifier que le lien vers "Extraction des données" est visible
- [ ] Cliquer sur le lien et vérifier que la page s'affiche correctement
- [ ] Tester chaque filtre individuellement:
  - [ ] Filtre par délégation
  - [ ] Filtre par campagne
  - [ ] Filtre par statut de paiement
- [ ] Tester les combinaisons de filtres
- [ ] Vérifier le format CSV
- [ ] Vérifier le format Excel
- [ ] Vérifier le téléchargement du fichier
- [ ] Vérifier les performances avec un grand volume de données

### 6.2 Tests de cas limites

- [ ] Aucun résultat trouvé (afficher un message clair)
- [ ] Tous les filtres vides (export complet - attention au volume)
- [ ] Délégation sans achats
- [ ] Campagne inactive

---

## Étape 7: Optimisation (Optionnel mais recommandé)

### 7.1 File d'attente pour les gros exports

Pour les exports volumineux, implémenter un système de file d'attente:

```php
// Créer un Job
php artisan make:job ExportDepotVenteJob

// Dans le Job, générer le fichier en arrière-plan
// Envoyer une notification quand l'export est prêt
```

### 7.2 Cache des requêtes fréquentes

```php
// Mettre en cache les délégations et campagnes
$delegations = Cache::remember('delegations_list', 3600, function() {
    return Delegation::select('id', 'delegation_name')->get();
});
```

### 7.3 Pagination ou limitation

```php
// Limiter le nombre de résultats exportables
$maxExport = 10000;
if ($query->count() > $maxExport) {
    return back()->withErrors(['error' => "Trop de résultats. Veuillez affiner vos filtres (max {$maxExport})."]);
}
```

---

## Étape 8: Documentation et Déploiement

### 8.1 Documenter les colonnes exportées

Créer un fichier `docs/data-extraction-columns.md` listant toutes les colonnes exportées et leur signification.

### 8.2 Déploiement

```bash
# Vider le cache
php artisan cache:clear
php artisan config:clear
php artisan route:clear
php artisan view:clear

# Vérifier les routes
php artisan route:list | grep "developer.data-extraction"
```

---

## Résumé des fichiers à créer/modifier

### Fichiers à créer:
1. ✅ `app/Http/Controllers/DeveloperDataExtractionController.php`
2. ✅ `resources/views/developer/data-extraction/index.blade.php`
3. ✅ (Optionnel) `app/Jobs/ExportDepotVenteJob.php` - Pour exports asynchrones

### Fichiers à modifier:
1. ✅ `routes/web.php` - Ajouter les routes
2. ✅ `resources/views/developer/index.blade.php` - Ajouter le lien/carte
3. ✅ (Optionnel) `app/Providers/AuthServiceProvider.php` - Ajouter une gate

---

## Estimation de la complexité

| Étape | Complexité | Temps estimé |
|-------|-----------|--------------|
| Étape 1: Routes | ⭐ Simple | 5 min |
| Étape 2: Controller | ⭐⭐ Moyenne | 1-2h |
| Étape 3: Vue | ⭐⭐ Moyenne | 1-2h |
| Étape 4: Intégration | ⭐ Simple | 15 min |
| Étape 5: Authorization | ⭐ Simple | 10 min |
| Étape 6: Tests | ⭐⭐ Moyenne | 1-2h |
| Étape 7: Optimisation | ⭐⭐⭐ Complexe | 2-4h |
| Étape 8: Déploiement | ⭐ Simple | 15 min |

**Total:** 6-12 heures selon le niveau d'optimisation

---

## Prochaines étapes

1. Valider ce plan avec le responsable technique
2. Commencer par l'Étape 1 (Routes)
3. Implémenter le controller (Étape 2)
4. Créer la vue (Étape 3)
5. Tester progressivement
6. Déployer en environnement de test
7. Recueillir les retours utilisateurs
8. Ajuster si nécessaire
9. Déployer en production

---

## Notes techniques importantes

### Relation entre les modèles pour la requête:

```
Purchase (purchases)
├── farmer_id → farmers.id
│   └── delegation → delegations.delegation_name
├── year_id → years.id (Campagne)
├── date_paiement (NULL = non payé, NOT NULL = payé)
│
└── depotventes (relation)
    ├── agribusiness_id → agribusinesses.id
    ├── due_date
    └── status
```

### Requête SQL équivalente:

```sql
SELECT 
    p.reference,
    p.setbc_reference,
    p.amount_push,
    p.cash_amount,
    p.total_weight,
    p.date_paiement,
    p.created_at as date_achat,
    f.name as farmer_name,
    f.phone as farmer_phone,
    f.card_number as farmer_card,
    d.delegation_name,
    y.name as campaign_name,
    y.type as campaign_type,
    dv.due_date,
    dv.status as depot_vente_status,
    a.name as agribusiness_name
FROM purchases p
INNER JOIN farmers f ON p.farmer_id = f.id
INNER JOIN delegations d ON f.delegation = d.delegation_name
LEFT JOIN years y ON p.year_id = y.id
INNER JOIN depotventes dv ON dv.purchase_id = p.id
LEFT JOIN agribusinesses a ON dv.agribusiness_id = a.id
WHERE p.id IN (SELECT purchase_id FROM depotventes)
-- Filtres optionnels:
-- AND d.id = ? (delegation)
-- AND y.id = ? (campagne)
-- AND p.date_paiement IS NOT NULL (payé)
-- AND p.date_paiement IS NULL (non payé)
```

---

**Document créé le:** 13 avril 2026  
**Version:** 1.0  
**Statut:** À valider
