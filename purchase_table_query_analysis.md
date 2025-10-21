# Analyse de la requête dans PurchaseTable.php

## Aperçu
La méthode `query()` dans `app/Http/Livewire/Purchase/PurchaseTable.php` est le cœur du système de récupération des données d'achat. Elle construit dynamiquement des requêtes Eloquent basées sur les rôles des utilisateurs, les permissions et les filtres sélectionnés pour fournir un accès approprié aux données d'achat dans la plateforme SETBC (Système d'enregistrement des transactions bord champ).

## Fonctionnement de la requête - Pas à pas

1. **Initialisation et configuration du contexte utilisateur** :
   - La méthode commence par déterminer le contexte de l'utilisateur en fonction de son type d'utilisateur (DELEGATION, CONSEIL, ADMIN, etc.)
   - Elle récupère les valeurs de session pour agribusiness_id, speculation_id et year_purchase_id
   - Elle configure le year_id en fonction de speculation_id, avec une gestion spéciale pour la spécification 'tout' (tous)

2. **Contrôle d'accès basé sur les rôles** :
   - Le système implémente une architecture multi-tenant sophistiquée où différents types d'utilisateurs voient différents sous-ensembles de données
   - Chaque type d'utilisateur a des modèles d'accès spécifiques qui garantissent l'isolement des données entre les coopératives et les régions
   - La logique d'accès empêche les utilisateurs non autorisés de voir les achats en dehors de leur périmètre

3. **Construction de la requête** :
   - Plutôt que de construire une seule requête monolithique, la méthode utilise une série de vérifications conditionnelles
   - Chaque type d'utilisateur est redirigé vers une méthode privée spécialisée (ex : `handleDelegationType()`, `handleAdminWithYearPurchase()`, etc.)
   - Chaque méthode spécialisée construit des requêtes appropriées pour le niveau d'accès et les besoins commerciaux de cet utilisateur

4. **Relations de données et chargement eager** :
   - Toutes les requêtes incluent un chargement eager des modèles liés : utilisateur, farmer, purchaseItems et year
   - Cela empêche les problèmes de requêtes N+1 et améliore considérablement les performances
   - Les relations sont nécessaires pour afficher des informations d'achat complètes dans le tableau

5. **Mécanismes de filtrage** :
   - **Filtres de date** : Appliqués universellement via la méthode `when()`, permettant aux utilisateurs de filtrer par plage de dates
   - **Filtres de recherche** : Implémentés via la méthode `applySearchFilters()`, permettant la recherche sur plusieurs champs et modèles liés
   - **Filtres de type d'achat** : Implémentés via la méthode `applySelectedTypePurchaseFilter()`, permettant de filtrer par statut de processus commercial (vente directe, vente en dépôt, statut de paiement, etc.)

6. **Filtres basés sur la logique métier** :
   - Le système inclut des filtres sophistiqués pour différents scénarios commerciaux :
     - 'VENTE DIRECTE' : Ventes directes sans depotventes (stockage)
     - 'DEPOT VENTE' : Ventes où les produits sont stockés pour une vente ultérieure
     - 'PAIEMENT EN ATTENTE/ÉFFECTUÉ' : Suivi du statut de paiement
   - Ces filtres permettent aux utilisateurs de suivre efficacement leurs processus commerciaux

7. **Considérations de performance et de sécurité** :
   - Le système de requête privilégie à la fois la performance et la sécurité
   - Le chargement eager empêche les requêtes N+1
   - Le filtrage basé sur les rôles garantit qu'aucune donnée non autorisée n'est accessible
   - Les index de base de données sont utilisés efficacement pour les opérations de filtrage courantes

8. **Flexibilité et extensibilité** :
   - La conception modulaire permet l'ajout facile de nouveaux types d'utilisateurs
   - Le système de filtre peut être étendu sans modifier la structure de base
   - La séparation des responsabilités facilite la maintenance

## Contexte commercial
Ce système de requête est essentiel pour la plateforme SETBC de négoce de produits agricoles en Côte d'Ivoire, où le suivi des achats de cacao et de café provenant des agriculteurs à travers divers processus de traitement et de paiement est essentiel. Le filtrage sophistiqué permet aux parties prenantes de surveiller :
- Le statut de paiement à travers différents types de transactions
- Les ventes directes par rapport aux ventes en dépôt
- Les performances à travers différentes coopératives, délégations et années
- Des historiques d'audit complets pour la traçabilité des produits

La conception de la requête est un morceau de code sophistiqué qui équilibre des exigences commerciales complexes avec des préoccupations de sécurité, de performance et de maintenabilité dans une plateforme de négoce agricole multi-tenant.