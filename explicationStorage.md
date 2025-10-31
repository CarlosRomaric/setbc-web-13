# Explication du fichier ExportStorageDataJob.php

## Objectif du fichier
Ce fichier contient une classe de job Laravel qui exporte les données des magasins (Storage) vers un fichier Excel et l'envoie par email. Le job est asynchrone, c'est-à-dire qu'il s'exécute en arrière-plan sans bloquer l'interface utilisateur.

## Structure du fichier

### Propriétés de la classe
- `$userId` : ID de l'utilisateur qui a lancé l'export
- `$queryStorage` : Ensemble des paramètres de la requête (IDs, filtres, etc.)
- `$email` : Adresse email où envoyer le fichier
- `$filename` : Nom du fichier Excel à générer
- `$startDate` et `$endDate` : Bornes de date pour filtrer les données

### Méthode `__construct()` 
Cette méthode initialise le job avec les paramètres requis :
- `$queryStorage` : contient les paramètres de filtrage
- `$email` : email de destination
- `$filename` : nom du fichier
- `$startDate` et `$endDate` : dates de filtrage optionnelles

## Méthode principale `handle()`

### Étape 1 : Récupération de la requête de base
```php
$query = $this->query($this->queryStorage);
```
Appelle la méthode `query()` pour obtenir une requête de base avec les filtres applicables selon le type d'utilisateur.

### Étape 2 : Filtrage par IDs sélectionnés
```php
$storageIds = collect($this->queryStorage['ids']);

if (!empty($storageIds->toArray())) {
    $query = $query->whereIn('id', $storageIds);
}
```
N'applique le filtre par ID que si des IDs sont effectivement spécifiés. Cela permet de s'assurer que la requête de base respecte les permissions avant d'appliquer les filtres spécifiques.

### Étape 3 : Filtrage par dates
```php
$startDate = $this->queryStorage['start_date'] ?? null;
$endDate = $this->queryStorage['end_date'] ?? null;

if ($startDate && $endDate) {
    $query = $query->whereBetween('created_at', [$startDate, $endDate]);
} elseif ($startDate) {
    $query = $query->where('created_at', '>=', $startDate);
} elseif ($endDate) {
    $query = $query->where('created_at', '<=', $endDate);
}
```
Applique les filtres de date si spécifiés dans les paramètres de requête.

### Étape 4 : Extraction des données
```php
$query->lazy()->each(function ($row) use (&$data, &$hasData) {
    $hasData = true;
    $buyer = $row->buyer_id ? optional($row->buyer)->address : '';
    $sigle = optional($row->agribusiness)->sigle;

    $data[] = [
        'Magasin'     => $row->name . ' ' . $row->town,
        'Cooperative' => $sigle . '-' . $buyer,
        'village'     => $row->town,
    ];
});
```
Parcourt les enregistrements récupérés et construit un tableau de données pour l'export Excel.

### Étape 5 : Génération du fichier et envoi par email
```php
$filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

Mail::send([], [], function ($message) use ($filePath) {
    $message->to([$this->email])
        ->subject('SETBC | Extraction en excel')
        ->attachData($filePath, $this->filename . '.xlsx', [
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
});
```
Génère le fichier Excel avec les données et l'envoie par email.

## Méthode `query()` - Logique de filtrage selon le type d'utilisateur

### Pour les utilisateurs de type "DELEGATION"
```php
if ($user->type == "DELEGATION") {
    $query = $query
        ->with('agribusiness', 'buyer')
        ->whereHas('agribusiness', function ($subquery) use ($user) {
            $subquery->where('delegation_id', '=', $user->delegation_id);
        })
        ->when($startDate, function ($query, $startDate) {
            $query->whereDate('created_at', '>=', $startDate);
        })
        ->when($endDate, function ($query, $endDate) {
            $query->whereDate('created_at', '<=', $endDate);
        });
}
```
- Joins les tables `agribusiness` et `buyer`
- Filtre uniquement les magasins appartenant à l'agribusiness de la délégation de l'utilisateur
- Applique les filtres de date si spécifiés

### Pour les utilisateurs de type "COOPERATIVE", "COOPERATIVE-SUPERVISEUR" ou "ADG"
```php
if ($user->type == "COOPERATIVE" || $user->type == "COOPERATIVE-SUPERVISEUR" || $user->type == "ADG") {
    $query = $query
        ->with('agribusiness', 'buyer')
        ->whereHas('agribusiness', function ($subquery) use ($user) {
            $subquery->where('agribusiness_id', '=', $user->agribusiness_id);
        })
        ->when($startDate, function ($query, $startDate) {
            $query->whereDate('created_at', '>=', $startDate);
        })
        ->when($endDate, function ($query, $endDate) {
            $query->whereDate('created_at', '<=', $endDate);
        })
        ->orderBy('created_at', 'desc');
}
```
- Joins les tables `agribusiness` et `buyer`
- Filtre uniquement les magasins appartenant à l'agribusiness de l'utilisateur
- Trie par date de création décroissante
- Applique les filtres de date si spécifiés

### Pour les utilisateurs de type "CONSEIL" ou "AUTRES"
```php
if ($user->type == "CONSEIL" || $user->type == "AUTRES") {
    $query = $query
        ->with('agribusiness', 'buyer')
        ->when($startDate, function ($query, $startDate) {
            $query->whereDate('created_at', '>=', $startDate);
        })
        ->when($endDate, function ($query, $endDate) {
            $query->whereDate('created_at', '<=', $endDate);
        })
        ->orderBy('created_at', 'desc');
}
```
- Joins les tables `agribusiness` et `buyer`
- Accès à tous les magasins (pas de restriction spécifique)
- Trie par date de création décroissante
- Applique les filtres de date si spécifiés

## Cas de résultat vide - Explication

Un résultat vide peut se produire si :
1. L'utilisateur n'a pas les permissions pour accéder aux données demandées
2. Les IDs sélectionnés ne correspondent à aucune donnée accessible par l'utilisateur
3. Les dates de filtrage excluent toutes les données
4. Il n'y a simplement aucune donnée dans la base pour les critères demandés

## Conclusion

Le fichier `ExportStorageDataJob.php` assure la conversion des données de stockage en fichier Excel envoyé par email, en respectant rigoureusement les permissions de l'utilisateur et en appliquant les filtres demandés. La logique de filtrage est identique à celle utilisée dans l'interface utilisateur pour garantir la cohérence des résultats.