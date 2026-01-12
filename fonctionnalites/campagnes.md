# Fonctionnalités de l'onglet Campagnes pour les utilisateurs COOPERATIVE et COOPERATIVE-SUPERVISEUR

## Vue d'ensemble

L'onglet "Campagnes" permet aux utilisateurs de type COOPERATIVE et COOPERATIVE-SUPERVISEUR de gérer et consulter les différentes campagnes agricoles. L'accès se fait via le lien "Campagnes" dans le menu principal qui pointe vers la route `backend.years.index`.

## Composants principaux

-   **Composant Livewire** : `YearTable` (app\Http\Livewire\year\YearTable.php)
-   **Vue** : `backend.year.index` qui inclut `livewire.year.index` qui affiche `livewire.year.year-table`

## Fonctionnalités disponibles

### 1. Liste des campagnes

-   Affichage paginé des campagnes avec recherche et filtrage
-   Colonnes affichées :
    -   Produit : Nom de la spéculation (ex. : Cacao, Café)
    -   Campagne : Nom de la campagne avec son type et son statut (En cours, Clôturé, En attente d'activation)
    -   Période : Dates de début et de fin de la campagne
    -   Quantité attendue (KG) : Quantité totale prévue pour la campagne
    -   Quantité achetée (KG) : Quantité réellement achetée pendant la campagne
    -   Prix Bord Champ (FCFA/KG) : Prix fixé pour l'achat
    -   Action : Bouton "Consulter" pour voir les détails

### 2. Filtrage et recherche

-   Recherche textuelle sur le nom, le type, le prix et la spéculation
-   Filtres par date de début et date de fin

### 3. Export de données

-   Possibilité d'exporter les données des campagnes en format Excel
-   Le bouton d'export est accessible via les actions groupées
-   Les données exportées incluent :
    -   Spéculation
    -   Campagne avec statut
    -   Période
    -   Quantité attendue (KG)
    -   Quantité achetée (KG)
    -   Prix bord champ

### 4. Consultation détaillée

-   Bouton "Consulter" pour chaque campagne permettant d'accéder aux détails
-   Depuis la page de détails, accès à d'autres fonctionnalités liées à la campagne :
    -   Historique des achats pour la campagne
    -   Paiements en attente
    -   Dépôts vente
    -   Chargements
    -   Rechargements
    -   Opérations déléguées

## Spécificités pour les utilisateurs COOPERATIVE et COOPERATIVE-SUPERVISEUR

### Accès aux données

-   Les utilisateurs n'ont accès qu'aux données liées à leur coopérative
-   Les calculs de quantités (attendue et achetée) sont filtrés selon l'agribusiness de l'utilisateur
-   Utilisation d'un système de cache Redis pour optimiser les performances

### Calcul des quantités

-   **Quantité attendue** : Calculée à partir des quotas des producteurs liés à la coopérative
-   **Quantité achetée** : Calculée à partir des achats effectués par la coopérative pour la campagne spécifique

### Interface utilisateur

-   Interface spécifique adaptée aux rôles COOPERATIVE et COOPERATIVE-SUPERVISEUR
-   Affichage des informations pertinentes pour la gestion des campagnes
-   Design responsive avec pagination et tri possible sur certaines colonnes

## Sécurité et permissions

-   Accès restreint aux utilisateurs de type COOPERATIVE et COOPERATIVE-SUPERVISEUR
-   Utilisation des méthodes `isAgribusinessAdmin()` et `isAgribusinessAdminSupervieur()` pour la vérification des droits
-   Les utilisateurs ne peuvent voir que les données liées à leur coopérative

## Fonctionnalités techniques

-   Mise à jour en temps réel via Livewire
-   Gestion des filtres persistants
-   Système de cache Redis pour les calculs de poids totaux
-   Validation des données côté serveur et client
-   Messages d'alerte interactifs via le package `jantinnerezo/livewire-alert`

## Navigation

-   Intégration dans le menu principal du backend
-   Lien direct dans le menu latéral : "Campagnes"
-   Interface accessible via la route `/backend/campagnes`
-   Navigation claire vers les détails des campagnes et les fonctionnalités associées
