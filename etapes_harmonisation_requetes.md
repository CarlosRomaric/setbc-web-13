# Étapes pour harmoniser les requêtes entre PisteurTable et PisteurDataJob

## Objectif
Assurer que la requête dans `PisteurTable.php` et `PisteurDataJob.php` produisent le même résultat.

## Étape 1 : Analyse des différences
- Comparer les méthodes `query()` dans `PisteurTable.php` et la logique dans `PisteurDataJob.php`
- Identifier les différences dans les filtres de sélection, notamment le filtre de type utilisateur
- Dans `PisteurTable`, la requête inclut les utilisateurs de type "PISTEUR" ET "DELEGUE avec référence 'A%'"
- Dans `PisteurDataJob`, la requête filtre UNIQUEMENT avec "PISTEUR"

## Étape 2 : Comprendre la logique de filtrage
- La méthode `query()` dans `PisteurTable` applique des conditions différentes selon le type d'utilisateur authentifié
- Elle inclut à la fois les "PISTEUR" et les "DELEGUE" avec référence "A%"
- `PisteurDataJob` ignore cette logique et applique un filtre restrictif

## Étape 3 : Modifier la logique de PisteurDataJob
- Copier la logique de `PisteurTable::query()` dans `PisteurDataJob`
- Supprimer le filtre `where('type', '=', 'PISTEUR')` qui est trop restrictif
- Appliquer la même logique conditionnelle selon le type d'utilisateur authentifié

## Étape 4 : Créer une méthode partagée (optionnel)
- Créer une méthode utilitaire dans un trait ou une classe parente pour partager la logique de requête
- Cela permet d'éviter la duplication de code entre les deux classes

## Étape 5 : Tester la modification
- Vérifier que les résultats sont identiques entre les deux requêtes
- S'assurer que les filtres de recherche, de date et de permissions sont correctement appliqués
- Confirmer que les mêmes types d'utilisateurs sont inclus dans les résultats

## Étape 6 : Mettre à jour les données exportées
- S'assurer que les données exportées via `PisteurDataJob` incluent les mêmes champs que ceux affichés dans `PisteurTable`
- Vérifier que les calculs de quantités achetées sont cohérents avec l'affichage dans la table

## Étape 7 : Validation finale
- Tester avec différents types d'utilisateurs (CONSEIL, COOPERATIVE, DELEGATION)
- Confirmer que les permissions sont correctement respectées
- Vérifier que les filtres de recherche et de date fonctionnent correctement dans les deux cas