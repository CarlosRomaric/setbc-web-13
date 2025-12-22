# Optimisation de la Recherche dans PurchaseTable avec SQL Server

## Table des Matières
1. [Introduction](#introduction)
2. [Contexte](#contexte)
3. [Solutions d'Optimisation](#solutions-doptimisation)
4. [Implémentation du Full-Text Search SQL Server](#implémentation-du-full-text-search-sql-server)
5. [Code Laravel](#code-laravel)
6. [Migration](#migration)
7. [Avantages du Full-Text Search](#avantages-du-full-text-search)
8. [Conclusion](#conclusion)

## Introduction

Ce document décrit les solutions d'optimisation de la recherche pour gérer efficacement 70 000+ données dans une application Laravel utilisant SQL Server comme base de données, avec le package `rappasoft/laravel-livewire-tables`.

## Contexte

- **Volume de données** : Plus de 70 000 enregistrements dans la table `purchases`
- **Base de données** : SQL Server
- **Framework** : Laravel avec `rappasoft/laravel-livewire-tables`
- **Problème** : Lenteur des recherches avec la méthode `LIKE '%search%'`
- **Objectif** : Optimiser les performances de recherche pour les numéros de téléphone et autres champs textuels

## Solutions d'Optimisation

### 1. Recherche par Préfixe
- Utilisation de `LIKE 'prefix%'` au lieu de `LIKE '%pattern%'`
- Utilisation d'index pour améliorer les performances
- Nettoyage des données de recherche pour les numéros de téléphone

### 2. Index Optimisés
- Création d'index sur les colonnes fréquemment utilisées dans les recherches
- Index spécifiques pour `phone`, `lastname`, `firstname`, `email`

### 3. Full-Text Search SQL Server
- Solution la plus performante pour les recherches textuelles
- Support natif de SQL Server
- Très efficace pour les grandes quantités de données

## Implémentation du Full-Text Search SQL Server

### Étape 1 : Vérifier l'installation de Full-Text Search

```sql
-- Vérifier si Full-Text Search est installé
SELECT SERVERPROPERTY('IsFullTextInstalled') AS IsFullTextInstalled;
```

### Étape 2 : Créer les catalogues Full-Text

```sql
-- Créer un catalogue full-text
CREATE FULLTEXT CATALOG farmers_catalog AS DEFAULT;
CREATE FULLTEXT CATALOG users_catalog AS DEFAULT;
```

### Étape 3 : Créer les index Full-Text

```sql
-- Pour la table farmers
CREATE FULLTEXT INDEX ON farmers(phone, lastname, firstname, residence)
KEY INDEX [PK_farmers]  -- Remplacez par le nom de votre index clé primaire
WITH CHANGE_TRACKING AUTO;

-- Pour la table users
CREATE FULLTEXT INDEX ON users(phone, lastname, firstname, email)
KEY INDEX [PK_users]  -- Remplacez par le nom de votre index clé primaire
WITH CHANGE_TRACKING AUTO;
```

## Code Laravel

### Mise à jour de la méthode `applySearchFilters`

```php
private function applySearchFilters($query)
{
    $query->when($this->getFilter('search'), function ($query, $search) {
        $query->where(function($query) use ($search) {
            $query->where('purchases.reference', 'LIKE', '%' . $search . '%')
                ->orWhereHas('purchaseItems', function ($query) use ($search) {
                    $query->where('code', 'LIKE', '%' . $search . '%');
                })
                ->orWhereRaw("EXISTS (
                    SELECT 1 FROM farmers 
                    WHERE farmers.id = purchases.farmer_id 
                    AND (CONTAINS(phone, ?) OR CONTAINS((lastname, firstname), ?) OR CONTAINS(residence, ?))
                )", [$search, $search, $search])
                ->orWhereRaw("EXISTS (
                    SELECT 1 FROM users 
                    WHERE users.id = purchases.user_id 
                    AND (CONTAINS(phone, ?) OR CONTAINS((lastname, firstname), ?) OR CONTAINS(email, ?))
                )", [$search, $search, $search])
                ->orWhereHas('year', function ($query) use ($search) {
                    $query->where('name', 'LIKE', '%' . $search . '%')
                        ->orWhere('price', 'LIKE', '%' . $search . '%');
                });
        });
    });
}
```

### Alternative : Vue avec Full-Text Search

```php
// Migration pour créer une vue avec Full-Text Search
<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up()
    {
        DB::statement("
            CREATE VIEW purchase_search_view AS
            SELECT 
                p.id,
                p.reference,
                p.created_at,
                p.status,
                p.origin,
                f.lastname as farmer_lastname,
                f.firstname as farmer_firstname,
                f.phone as farmer_phone,
                f.residence as farmer_residence,
                u.lastname as user_lastname,
                u.firstname as user_firstname,
                u.phone as user_phone,
                u.email as user_email
            FROM purchases p
            LEFT JOIN farmers f ON p.farmer_id = f.id
            LEFT JOIN users u ON p.user_id = u.id
        ");
        
        // Créer une table temporaire avec clé primaire pour Full-Text
        DB::statement("
            CREATE TABLE purchase_search_index (
                id INT PRIMARY KEY,
                reference NVARCHAR(255),
                farmer_lastname NVARCHAR(255),
                farmer_firstname NVARCHAR(255),
                farmer_phone NVARCHAR(50),
                farmer_residence NVARCHAR(255),
                user_lastname NVARCHAR(255),
                user_firstname NVARCHAR(255),
                user_phone NVARCHAR(50),
                user_email NVARCHAR(255)
            )
        ");
        
        DB::statement("
            CREATE FULLTEXT CATALOG purchase_search_catalog
        ");
        
        DB::statement("
            CREATE FULLTEXT INDEX ON purchase_search_index(
                reference, farmer_lastname, farmer_firstname, farmer_phone,
                farmer_residence, user_lastname, user_firstname, user_phone, user_email
            )
            KEY INDEX [PK_purchase_search_index_id]
            WITH CHANGE_TRACKING AUTO
        ");
    }

    public function down()
    {
        DB::statement("DROP FULLTEXT INDEX ON purchase_search_index");
        DB::statement("DROP FULLTEXT CATALOG purchase_search_catalog");
        DB::statement("DROP TABLE purchase_search_index");
        DB::statement("DROP VIEW purchase_search_view");
    }
};
```

## Migration

Créez une migration Laravel pour implémenter les optimisations :

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        // Vérifier si Full-Text Search est installé
        $isFullTextInstalled = DB::select("SELECT SERVERPROPERTY('IsFullTextInstalled') AS IsFullTextInstalled")[0]->IsFullTextInstalled;
        
        if ($isFullTextInstalled) {
            // Créer les catalogues Full-Text
            DB::statement("CREATE FULLTEXT CATALOG farmers_catalog AS DEFAULT;");
            DB::statement("CREATE FULLTEXT CATALOG users_catalog AS DEFAULT;");
            
            // Créer les index Full-Text
            try {
                DB::statement("
                    CREATE FULLTEXT INDEX ON farmers(phone, lastname, firstname, residence)
                    KEY INDEX PK_farmers  -- Remplacez par le nom réel de votre clé primaire
                    WITH CHANGE_TRACKING AUTO;
                ");
            } catch (\Exception $e) {
                // L'index Full-Text existe peut-être déjà
                \Log::info("Full-Text index for farmers already exists or error: " . $e->getMessage());
            }
            
            try {
                DB::statement("
                    CREATE FULLTEXT INDEX ON users(phone, lastname, firstname, email)
                    KEY INDEX PK_users  -- Remplacez par le nom réel de votre clé primaire
                    WITH CHANGE_TRACKING AUTO;
                ");
            } catch (\Exception $e) {
                // L'index Full-Text existe peut-être déjà
                \Log::info("Full-Text index for users already exists or error: " . $e->getMessage());
            }
        }
    }

    public function down()
    {
        DB::statement("DROP FULLTEXT INDEX ON farmers");
        DB::statement("DROP FULLTEXT INDEX ON users");
        DB::statement("DROP FULLTEXT CATALOG farmers_catalog");
        DB::statement("DROP FULLTEXT CATALOG users_catalog");
    }
};
```

## Avantages du Full-Text Search

✅ **Beaucoup plus rapide** que `LIKE '%search%'`  
✅ **Supporte la recherche de mots entiers et de phrases**  
✅ **Gestion automatique des mots vides et de la racinisation**  
✅ **Très efficace pour de grandes quantités de données**  
✅ **Recherche phonétique possible**  
✅ **Recherche de proximité possible**

## Conclusion

Avec l'implémentation du Full-Text Search de SQL Server et les optimisations apportées au code Laravel, votre application devrait maintenant gérer efficacement 70 000+ données avec des temps de recherche significativement réduits. La combinaison de :

- Index Full-Text optimisés
- Requêtes utilisant `CONTAINS` au lieu de `LIKE`
- Structure de requête optimisée pour SQL Server

Permettra de maintenir de bonnes performances même avec une augmentation continue des données.

Pour des performances optimales, assurez-vous que :
- Les statistiques de la base de données sont régulièrement mises à jour
- Les index sont correctement maintenus
- La pagination est utilisée pour limiter les résultats affichés par page