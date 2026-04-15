# Plan d'action: Extraction des Producteurs Pré-enregistrés

## Objectif
Ajouter un nouveau module d'extraction des producteurs pré-enregistrés dans la page `/developer` avec :
- Extraction **tous** les producteurs pré-enregistrés (kyc = -2)
- Extraction **par coopérative** (agribusiness) des producteurs pré-enregistrés
- Extraction **par délégation régionale** des producteurs pré-enregistrés
- Export au format CSV (compatible Excel)

**Critère important :** Seuls les producteurs avec `kyc = -2` sont considérés comme "pré-enregistrés".

---

## Étape 1: Créer les Routes

### 1.1 Ajouter dans `routes/web.php`

Ajouter après les routes de cooperative-extraction existantes :

```php
// Data Extraction - Farmers
Route::get('/developer/farmer-extraction', [\App\Http\Controllers\DeveloperFarmerExtractionController::class, 'index'])->name('developer.farmer-extraction.index');
Route::post('/developer/farmer-extraction/export', [\App\Http\Controllers\DeveloperFarmerExtractionController::class, 'export'])->name('developer.farmer-extraction.export');
Route::get('/developer/farmer-extraction/download/{filename}', [\App\Http\Controllers\DeveloperFarmerExtractionController::class, 'download'])->name('developer.farmer-extraction.download');
```

---

## Étape 2: Analyser le Modèle Farmer

### 2.1 Champs à extraire

**Données principales :**
- ID (identifier)
- Nom (lastname)
- Prénom (firstname)
- Civilité (civility)
- Téléphone principal (phone)
- Téléphone secondaire (other_phone)
- Ancien téléphone (older_phone)
- Sous-préfecture
- Lieu de naissance
- Lieu de résidence
- Date de naissance

**Données de liaison :**
- Coopérative liée (via agribusiness_id)
- Délégation régionale
- Département
- Acheteur (buyer)

**Données temporelles :**
- Date de création (`created_at`)
- Date de dernière modification (`updated_at`)

### 2.2 Relations à charger
- `agribusiness` (coopérative)
- `delegationRegional` (via delegation → delegation_name)
- `departementRelation`
- `buyer`

---

## Étape 3: Créer le Controller

### 3.1 Fichier : `app/Http/Controllers/DeveloperFarmerExtractionController.php`

**Méthodes :**

#### `index()`
- Afficher la page avec le formulaire
- Charger les coopératives (agribusinesses) pour le filtre optionnel
- Charger les délégations pour le filtre optionnel
- Retourner la vue `developer.farmer-extraction.index`

#### `export(Request $request)`
- Valider les inputs :
  - `extraction_type` : `all`, `cooperative` ou `delegation`
  - `agribusiness_id` : filtre par coopérative (si type = cooperative)
  - `delegation_id` : filtre par délégation (si type = delegation)
  - `export_format` : csv
- Construire la requête Eloquent avec les filtres
- Compter les résultats (limite : 50,000)
- Générer le fichier CSV
- Retourner JSON avec le nom du fichier

**Logique de filtrage :**

```php
$query = Farmer::where('kyc', -2) // Uniquement les producteurs pré-enregistrés
    ->with([
        'agribusiness',
        'delegationRegional',
        'departementRelation',
        'buyer'
    ]);

// Filtre par coopérative
if ($filters['extraction_type'] === 'cooperative' && !empty($filters['agribusiness_id'])) {
    $query->where('agribusiness_id', $filters['agribusiness_id']);
}

// Filtre par délégation
if ($filters['extraction_type'] === 'delegation' && !empty($filters['delegation_id'])) {
    $delegationName = Delegation::where('id', $filters['delegation_id'])->value('delegation_name');
    if ($delegationName) {
        $query->where('delegation', $delegationName);
    }
}
```

#### `download($filename)`
- Vérifier que le fichier existe
- Retourner le fichier en téléchargement

---

## Étape 4: Créer la Vue

### 4.1 Fichier : `resources/views/developer/farmer-extraction/index.blade.php`

**Design :** Même style que `cooperative-extraction/index.blade.php` (gradient violet)

**Structure :**

```blade
<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-dark mb-4">
    <!-- Retour au tableau de bord -->
</nav>

<!-- Page Header -->
<div class="page-header text-center">
    <h1>
        <i class="fas fa-users me-3"></i>
        Extraction des Producteurs Pré-enregistrés
    </h1>
    <p>Extrayez la liste des producteurs avec leurs informations</p>
</div>

<!-- Alert Messages -->
<!-- ... -->

<!-- Formulaire de filtrage -->
<div class="row justify-content-center mb-4">
    <div class="col-lg-8">
        <div class="main-card">
            <h4 class="mb-4">
                <i class="fas fa-filter me-2" style="color: #667eea;"></i>
                Filtres d'extraction
            </h4>

            <form id="extractionForm" action="{{ route('developer.farmer-extraction.export') }}" method="POST">
                @csrf

                <!-- Type d'extraction -->
                <div class="row mb-3">
                    <div class="col-md-12">
                        <label class="form-label fw-bold">
                            <i class="fas fa-list me-1"></i>
                            Type d'extraction
                        </label>
                        <div class="btn-group w-100" role="group">
                            <input type="radio" class="btn-check" name="extraction_type"
                                   id="typeAll" value="all" checked>
                            <label class="btn btn-outline-primary" for="typeAll">
                                <i class="fas fa-globe me-1"></i>
                                Tous les producteurs
                            </label>

                            <input type="radio" class="btn-check" name="extraction_type"
                                   id="typeCooperative" value="cooperative">
                            <label class="btn btn-outline-primary" for="typeCooperative">
                                <i class="fas fa-building me-1"></i>
                                Par coopérative
                            </label>

                            <input type="radio" class="btn-check" name="extraction_type"
                                   id="typeDelegation" value="delegation">
                            <label class="btn btn-outline-primary" for="typeDelegation">
                                <i class="fas fa-map-marker-alt me-1"></i>
                                Par délégation
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Filtre: Coopérative (affiché seulement si type = cooperative) -->
                <div id="cooperativeField" style="display: none;">
                    <div class="row mb-3">
                        <div class="col-md-12">
                            <label for="agribusiness_id" class="form-label fw-bold">
                                <i class="fas fa-building me-1"></i>
                                Coopérative
                            </label>
                            <select name="agribusiness_id" id="agribusiness_id" class="form-select">
                                <option value="">Sélectionner une coopérative</option>
                                @foreach($agribusinesses as $agribusiness)
                                    <option value="{{ $agribusiness->id }}">
                                        {{ $agribusiness->name }} ({{ $agribusiness->reference }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Filtre: Délégation (affiché seulement si type = delegation) -->
                <div id="delegationField" style="display: none;">
                    <div class="row mb-3">
                        <div class="col-md-12">
                            <label for="delegation_id" class="form-label fw-bold">
                                <i class="fas fa-map-marker-alt me-1"></i>
                                Délégation Régionale
                            </label>
                            <select name="delegation_id" id="delegation_id" class="form-select">
                                <option value="">Sélectionner une délégation</option>
                                @foreach($delegations as $delegation)
                                    <option value="{{ $delegation->id }}">
                                        {{ $delegation->delegation_name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Format d'export -->
                <div class="row mb-3">
                    <div class="col-md-12">
                        <label for="export_format" class="form-label fw-bold">
                            <i class="fas fa-file me-1"></i>
                            Format d'export
                        </label>
                        <select name="export_format" id="export_format" class="form-select">
                            <option value="csv">CSV (recommandé)</option>
                        </select>
                    </div>
                </div>

                <!-- Bouton d'export -->
                <div class="row mt-4">
                    <div class="col-12 text-center">
                        <button type="submit" class="btn btn-export btn-lg px-5" id="btnExport">
                            <span class="loading-spinner spinner-border spinner-border-sm me-2"
                                  role="status" id="loadingSpinner"></span>
                            <i class="fas fa-download me-2" id="btnIcon"></i>
                            <span id="btnText">Exporter les données</span>
                        </button>
                        <div class="mt-2">
                            <small class="text-muted">
                                <i class="fas fa-info-circle me-1"></i>
                                Limite : 50 000 enregistrements par export
                            </small>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Colonnes exportées -->
<!-- ... (voir ci-dessous) -->

<!-- JavaScript -->
<script>
// Afficher/masquer les champs selon le type d'extraction
document.querySelectorAll('input[name="extraction_type"]').forEach(radio => {
    radio.addEventListener('change', function() {
        const cooperativeField = document.getElementById('cooperativeField');
        const delegationField = document.getElementById('delegationField');

        // Cacher tous les champs
        cooperativeField.style.display = 'none';
        delegationField.style.display = 'none';

        // Afficher le champ correspondant
        if (this.value === 'cooperative') {
            cooperativeField.style.display = 'block';
        } else if (this.value === 'delegation') {
            delegationField.style.display = 'block';
        }
    });
});

// Même logique AJAX que cooperative-extraction pour le bouton
</script>
```

---

## Étape 5: Définir les Colonnes à Exporter

### 5.1 En-têtes CSV

```php
return [
    'identifier',
    'lastname',
    'firstname',
    'civility',
    'phone',
    'other_phone',
    'older_phone',
    'sub_prefecture',
    'birth_place',
    'residence',
    'birthday',
    'delegation',
    'departement',
    'agribusiness_name',
    'agribusiness_reference',
    'created_at',
    'updated_at',
];
```

### 5.2 Logique de formatage

```php
private function formatFarmerRow($farmer)
{
    return [
        $farmer->identifier ?? '',
        $farmer->lastname ?? '',
        $farmer->firstname ?? '',
        $farmer->civility ?? '',
        $farmer->phone ?? '',
        $farmer->other_phone ?? '',
        $farmer->older_phone ?? '',
        $farmer->sub_prefecture ?? '',
        $farmer->birth_place ?? '',
        $farmer->residence ?? '',
        $farmer->birthday ? Carbon::parse($farmer->birthday)->format('Y-m-d') : '',
        $farmer->delegation ?? '',
        $farmer->departement ?? '',
        $farmer->agribusiness ? $farmer->agribusiness->name : '',
        $farmer->agribusiness ? $farmer->agribusiness->reference : '',
        $farmer->created_at ? Carbon::parse($farmer->created_at)->format('Y-m-d H:i:s.000') : '',
        $farmer->updated_at ? Carbon::parse($farmer->updated_at)->format('Y-m-d H:i:s.000') : '',
    ];
}
```

---

## Étape 6: Intégration dans la page /developer

### 6.1 Modifier `resources/views/developer/index.blade.php`

Ajouter une nouvelle carte dans la grille "Specialized Tool Cards" après la carte "Extraction des coopératives" :

```blade
<!-- Farmer Extraction -->
<div class="col-md-6 col-lg-4">
    <div class="text-center developer-card">
        <i class="fas fa-users tool-icon"></i>
        <h3>Extraction des producteurs</h3>
        <p class="text-muted">Extraire la liste des producteurs pré-enregistrés (tous, par coopérative ou délégation)</p>
        <a href="{{ route('developer.farmer-extraction.index') }}" class="btn btn-developer">
            Extraire les producteurs
        </a>
    </div>
</div>
```

---

## Étape 7: Authorization

Utiliser la même gate que pour l'extraction des données :

```php
$this->authorize('viewDeveloper');
```

---

## Étape 8: Tests

### 8.1 Tests manuels

- [ ] Accéder à `/developer` et vérifier la nouvelle carte
- [ ] Cliquer et accéder à la page d'extraction
- [ ] Tester l'extraction "Tous les producteurs"
- [ ] Tester l'extraction "Par coopérative" avec sélection
- [ ] Tester l'extraction "Par délégation" avec sélection
- [ ] Vérifier le fichier CSV généré
- [ ] Vérifier l'encodage (accents dans Excel)
- [ ] Tester avec plus de 50,000 producteurs (message d'erreur)
- [ ] Tester avec 0 résultat

### 8.2 Cas limites

- [ ] Coopérative sans producteur
- [ ] Délégation sans producteur
- [ ] Producteur sans coopérative (agribusiness_id = null)
- [ ] Producteur sans délégation

---

## Étape 9: Optimisation

### 9.1 Requêtes optimisées

- ✅ Utiliser `with()` pour eager loading des relations
- ✅ Pas de chargement des `purchases` (juste les infos du producteur)
- ✅ Filtre par délégation via champ `delegation` (string)

### 9.2 Encodage CSV

Même approche que `cooperative-extraction` :
- ISO-8859-15 pour compatibilité Excel Windows
- `\r\n` pour les retours à la ligne
- Échappement des guillemets

---

## Résumé des fichiers à créer/modifier

### Fichiers à créer :
1. `app/Http/Controllers/DeveloperFarmerExtractionController.php`
2. `resources/views/developer/farmer-extraction/index.blade.php`

### Fichiers à modifier :
1. `routes/web.php` - Ajouter 3 routes
2. `resources/views/developer/index.blade.php` - Ajouter la carte

---

## Estimation de la complexité

| Étape | Complexité | Temps estimé |
|-------|-----------|--------------|
| Étape 1: Routes | ⭐ Simple | 5 min |
| Étape 2: Analyse modèle | ⭐ Simple | 10 min |
| Étape 3: Controller | ⭐⭐ Moyenne | 1-2h |
| Étape 4: Vue | ⭐⭐ Moyenne | 1-2h |
| Étape 5: Colonnes | ⭐ Simple | 30 min |
| Étape 6: Intégration | ⭐ Simple | 10 min |
| Étape 7: Authorization | ⭐ Simple | 5 min |
| Étape 8: Tests | ⭐⭐ Moyenne | 1-2h |
| Étape 9: Optimisation | ⭐ Simple | 30 min |

**Total:** 4-7 heures

---

## Prochaines étapes

1. Valider ce plan
2. Commencer par les routes
3. Implémenter le controller
4. Créer la vue
5. Tester progressivement
6. Déployer en environnement de test
7. Recueillir les retours
8. Déployer en production

---

## Notes techniques importantes

### Modèle Farmer (relations clés)

```php
// Relations principales
class Farmer extends Model {
    public function agribusiness() {
        return $this->belongsTo(Agribusiness::class);
    }

    public function delegationRegional() {
        return $this->belongsTo(Delegation::class, 'delegation', 'delegation_name');
    }

    public function departementRelation() {
        return $this->belongsTo(Departement::class, 'departement', 'name');
    }

    public function buyer() {
        return $this->belongsTo(Buyer::class);
    }

    public function purchases() {
        return $this->hasMany(Purchase::class);
    }
}
```

### Champs de la table farmers

```
- id (UUID, primary key)
- identifier (string, unique)
- lastname (string)
- firstname (string)
- civility (string, nullable)
- phone (string, unique)
- birthday (date, nullable)
- other_phone (string, nullable)
- older_phone (string, nullable)
- sub_prefecture (string, nullable)
- birth_place (string, nullable)
- residence (string, nullable)
- delegation (string, nullable) - nom de la délégation
- departement (string, nullable)
- picture (longText, nullable)
- agribusiness_id (UUID, FK, nullable)
- buyer_id (UUID, FK, nullable)
- created_at (timestamp)
- updated_at (timestamp)
```

### Requête SQL pour les filtres

```sql
SELECT
    f.identifier,
    f.lastname,
    f.firstname,
    f.civility,
    f.phone,
    f.other_phone,
    f.older_phone,
    f.sub_prefecture,
    f.birth_place,
    f.residence,
    f.birthday,
    f.delegation,
    f.departement,
    a.name as agribusiness_name,
    a.reference as agribusiness_reference,
    f.created_at,
    f.updated_at
FROM farmers f
LEFT JOIN agribusinesses a ON f.agribusiness_id = a.id
WHERE f.kyc = -2
-- Filtres optionnels:
-- AND f.agribusiness_id = ? (par coopérative)
-- AND f.delegation = ? (par délégation)
ORDER BY f.created_at DESC
LIMIT 50000
```

### Différences avec l'extraction des coopératives

| Aspect | Coopératives | Producteurs |
|--------|--------------|-------------|
| Filtres | Toutes, par période, délégation | Tous, par coopérative, par délégation |
| Modèle | Agribusiness | Farmer |
| Relations | delegation, farmers (count), purchases | agribusiness, delegationRegional |
| Colonnes | 12 colonnes | 17 colonnes |
| Statistiques | Nombre producteurs, achats, montants | Aucune (juste infos producteur) |

---

**Document créé le:** 15 avril 2026
**Version:** 1.0
**Statut:** À valider
