# Plan d'amélioration du système d'extraction des achats (PurchaseExcel)

## 1. Objectif Principal

Améliorer le système d'extraction des achats effectués par les producteurs pour permettre :
- L'extraction sur une période donnée (filtre de date de début et date de fin)
- L'extraction de plus de 5000 données sans problèmes de performance ou de mémoire
- Maintenir la compatibilité avec le système existant

## 2. Analyse du système existant

### 2.1 Composants Livewire actuels
- `app/Http/Livewire/Farmer/PurchaseExcel.php` - Extraction spécifique à un producteur
- `app/Http/Livewire/Purchase/PurchaseExcel.php` - Extraction globale des achats
- `app/Http/Livewire/Year/PurchaseExcel.php` - Extraction par année

### 2.2 Jobs d'exportation actuels
- `app/Jobs/PurchaseExportDataJob.php` - Gestion des exports généraux
- `app/Jobs/PurchaseFarmerDataJob.php` - Gestion des exports pour un producteur spécifique
- `app/Jobs/PurchaseExportYearDataJob.php` - Gestion des exports par année

### 2.3 Problèmes identifiés
- Absence de filtre par date dans le formulaire d'extraction
- Limitation de performance pour les exports > 5000 enregistrements
- Utilisation de `chunk(2000)` dans les requêtes pour gérer la mémoire
- Pas de pagination ou de gestion optimisée de gros volumes de données

## 3. Améliorations à implémenter

### 3.1 Ajout de filtres de date dans les composants Livewire

#### 3.1.1 Modifications des composants Livewire
- Ajouter les propriétés `startDate` et `endDate` aux 3 classes PurchaseExcel
- Mettre à jour les fichiers de vue pour inclure les champs de date
- Adapter la logique d'export pour inclure les filtres de date

#### 3.1.2 Formulaire d'extraction modifié
- Champ input pour la date de début (startDate)
- Champ input pour la date de fin (endDate)
- Option pour extraire sans date (toutes les données)
- Validation des dates (endDate >= startDate)

### 3.2 Amélioration des jobs pour gérer de gros volumes

#### 3.2.1 Optimisation des requêtes
- Utilisation de `cursor()` pour les requêtes à très grande échelle
- Utilisation de `lazy()` ou `chunkMap()` pour une meilleure gestion de la mémoire
- Optimisation des relations chargées (limiter les `with()` aux relations nécessaires)

#### 3.2.2 Gestion de la mémoire pour +5000 enregistrements
- Utilisation de fichiers temporaires pour éviter de tout charger en mémoire
- Utilisation du package `laravel-excel` avec le mode streaming
- Implémentation d'un système de batching en arrière-plan

#### 3.2.3 Amélioration du ExportExcel class
- Utilisation de `FromQuery` au lieu de `FromCollection` pour les grandes quantités
- Utilisation de `WithChunkReading` pour la lecture par morceaux
- Optimisation du style Excel pour éviter la surcharge mémoire

## 4. Implémentation détaillée

### 4.1 Étape 1 : Mise à jour des composants Livewire

#### 4.1.1 Ajouter les propriétés de date aux classes
```php
public $startDate = null;
public $endDate = null;
```

#### 4.1.2 Mise à jour des méthodes
- Ajouter validation pour s'assurer que endDate >= startDate
- Passer les dates dans le dispatch des jobs

#### 4.1.3 Mise à jour des vues
```html
<div class="w-full px-3 mb-6 md:mb-0">
    <label class="block mb-2 text-xs font-bold tracking-wide text-gray-700 uppercase" for="startDate">
        Date de début
    </label>
    <input
        class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white"
        wire:model.lazy="startDate"
        type="date"
        id="startDate">
</div>

<div class="w-full px-3 mb-6 md:mb-0">
    <label class="block mb-2 text-xs font-bold tracking-wide text-gray-700 uppercase" for="endDate">
        Date de fin
    </label>
    <input
        class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white"
        wire:model.lazy="endDate"
        type="date"
        id="endDate">
</div>
```

### 4.2 Étape 2 : Mise à jour des Jobs

#### 4.2.1 Modification des constructeurs
Ajouter les paramètres de date dans les constructeurs des jobs:
```php
public $startDate;
public $endDate;

public function __construct($queryPurchase, $email, $filename, $startDate = null, $endDate = null)
{
    $this->queryPurchase = $queryPurchase;
    $this->email = $email;
    $this->filename = $filename;
    $this->startDate = $startDate;
    $this->endDate = $endDate;
}
```

#### 4.2.2 Application des filtres de date
Dans la méthode `query()` de chaque job, ajouter:
```php
if ($this->startDate) {
    $query->whereDate('created_at', '>=', $this->startDate);
}

if ($this->endDate) {
    $query->whereDate('created_at', '<=', $this->endDate);
}
```

### 4.3 Étape 3 : Optimisation pour les grandes quantités de données

#### 4.3.1 Amélioration de la gestion mémoire
- Utilisation de `lazy()` à la place de `chunk()` pour une gestion plus efficace de la mémoire
- Implémentation d'un export par lots (batch) pour éviter de tout charger en mémoire
- Utilisation de fichiers temporaires pour les très gros exports

#### 4.3.2 Nouvelle approche pour le traitement des données
```php
// Utilisation d'un générateur pour économiser la mémoire
private function generateRows()
{
    $query = $this->query();
    
    if ($this->startDate) {
        $query->whereDate('created_at', '>=', $this->startDate);
    }
    
    if ($this->endDate) {
        $query->whereDate('created_at', '<=', $this->endDate);
    }
    
    foreach ($query->lazy(500) as $row) {
        yield $this->formatRow($row);
    }
}
```

### 4.4 Étape 4 : Amélioration du ExportExcel class

#### 4.4.1 Utilisation de FromQuery pour les très grands exports
```php
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\Exportable;

class ExportExcel implements FromQuery, WithHeadings, WithStyles
{
    use Exportable;
    
    public function query()
    {
        // Retourne une requête au lieu d'une collection
    }
}
```

## 5. Adaptation des 3 composants existants

### 5.1 Farmer\PurchaseExcel.php
- Ajouter les propriétés de date
- Mettre à jour la vue pour inclure les champs de date
- Passer les dates au job PurchaseFarmerDataJob

### 5.2 Purchase\PurchaseExcel.php  
- Ajouter les propriétés de date
- Mettre à jour la vue pour inclure les champs de date
- Passer les dates au job PurchaseExportDataJob

### 5.3 Year\PurchaseExcel.php
- Ajouter les propriétés de date
- Mettre à jour la vue pour inclure les champs de date
- Passer les dates au job PurchaseExportYearDataJob

## 6. Tests et validation

### 6.1 Tests à réaliser
- Test fonctionnel avec une plage de dates
- Test de performance avec 10,000+ enregistrements
- Test de la gestion mémoire
- Test de l'envoi par email du fichier exporté
- Test de la structure du fichier Excel généré

### 6.2 Scénarios de test
- Extraction avec plage de dates valide
- Extraction avec dates inversées (should fail validation)
- Extraction avec dates dans le futur (should return empty/no results)
- Extraction de très grande quantité de données (> 10,000)
- Extraction sans filtre de date (ancien comportement)

## 7. Considérations techniques

### 7.1 Performance
- Pagination intelligente des requêtes pour éviter le chargement excessif en mémoire
- Limiter les jointures inutiles dans les requêtes
- Utilisation d'index appropriés sur les colonnes de date

### 7.2 Sécurité
- Validation des entrées de dates
- Vérification des permissions d'accès aux données
- Limitation de la quantité de données extraites par utilisateur

### 7.3 Surveillance
- Ajout de logs pour surveiller l'utilisation du système d'export
- Métriques sur le temps de traitement et l'utilisation mémoire
- Notifications pour les échecs d'export

## 8. Plan d'implémentation

### Phase 1 : Base (Semaine 1)
- Mise à jour des composants Livewire avec les champs de dates
- Mise à jour des vues
- Tests unitaires

### Phase 2 : Intégration (Semaine 2)  
- Mise à jour des jobs pour gérer les filtres de date
- Tests fonctionnels

### Phase 3 : Optimisation (Semaine 3)
- Amélioration de la gestion mémoire pour de gros exports
- Tests de performance et optimisation finale
- Documentation et déploiement

## 9. Impact sur le système existant

### 9.1 Rétrocompatibilité
- Les fonctionnalités existantes restent inchangées
- Les appels sans dates devraient fonctionner comme avant
- Paramètre optionnel pour la date dans les jobs

### 9.2 Dépendances
- S'assurer que les composants existants fonctionnent toujours
- Vérifier l'impact sur les autres fonctionnalités qui pourraient utiliser les jobs

## 10. Todo list des actions à effectuer dans l'ordre

1. **Modifier les composants Livewire PurchaseExcel**
   - Ajouter les propriétés `startDate` et `endDate` dans les trois classes
   - Mettre en place la validation des dates (endDate >= startDate)
   - Mettre à jour la méthode d'export pour inclure les dates dans le dispatch

2. **Améliorer les vues des composants**
   - Ajouter les champs de date dans les trois fichiers Blade
   - Mettre en place l'interface utilisateur pour la sélection de la période

3. **Mettre à jour les jobs d'exportation**
   - Modifier les constructeurs pour accepter les dates
   - Intégrer les filtres de date dans les requêtes
   - Optimiser la gestion de la mémoire pour de gros volumes

4. **Améliorer la gestion mémoire pour +5000 enregistrements**
   - Implementer l'utilisation de `lazy()` ou `cursor()` pour économiser la mémoire
   - Utiliser des fichiers temporaires pour éviter de tout charger en mémoire
   - Optimiser la classe ExportExcel pour les grandes quantités

5. **Tester et valider**
   - Vérifier le bon fonctionnement avec des dates valides
   - Tester les extractions de grandes quantités (> 5000 enregistrements)
   - Vérifier la rétocompatibilité