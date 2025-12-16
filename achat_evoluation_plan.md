# Plan pour la courbe d'évolution des types d'achat

## Objectif
Créer une courbe d'évolution montrant l'évolution des différents types d'achats (ONLINE et OFFLINE) au cours de la campagne en cours.

## Informations connues
- Types d'achats : Déterminés par le champ `origin` dans la table `purchases` avec valeurs possibles 'ONLINE' et 'OFFLINE'
- Période de la campagne : Délimitée par `year_start_at` et `year_end_at` dans la table `years` 
- Campagne en cours : Celle où `state = 1` dans la table `years`

## Étapes de mise en œuvre

### 1. Création du contrôleur
- Créer un contrôleur `PurchaseEvolutionController`
- Ajouter une méthode pour récupérer les données d'évolution
- Ajouter une méthode pour afficher la page de visualisation

### 2. Logique de récupération des données
- Récupérer la campagne active (où state = 1)
- Calculer l'évolution des achats par type (ONLINE/OFFLINE) sur la période
- Aggréger les données par mois
- Inclure les poids totaux en tonnes (poids divisé par 1000)

### 3. Format des données
- Structurer les données pour être utilisées par une bibliothèque de graphiques (comme Chart.js)
- Labels : Les mois de la campagne
- Données : Séries pour chaque type d'achat (ONLINE, OFFLINE)
- Chaque série contient les valeurs mensuelles

### 4. Création de la vue
- Créer une vue Blade pour afficher le graphique
- Intégrer une bibliothèque de graphiques (Chart.js)
- Charger les données via AJAX ou directement dans la vue

### 5. Route
- Ajouter une route pour accéder à la page
- Ajouter une route API pour les données du graphique

### 6. Tests
- Vérifier que la courbe s'affiche correctement
- Vérifier que les données sont correctement calculées
- Vérifier que la période correspond à la campagne active

## Structure de la solution

### Fichiers à créer
1. `app/Http/Controllers/Admin/PurchaseEvolutionController.php`
2. `resources/views/backend/purchase/evolution.blade.php`
3. Ajouter les routes dans `routes/web.php`

### Données affichées
- Axe X : Mois de la campagne (de year_start_at à year_end_at)
- Axe Y : Poids total en tonnes
- Séries : 
  - ACHATS EN LIGNE (origin = 'ONLINE')
  - ACHATS HORS LIGNE (origin = 'OFFLINE')

## Fonctionnalités
- Visualisation graphique de l'évolution des types d'achats
- Affichage des totaux mensuels par type
- Période de la campagne active
- Calcul des poids en tonnes à partir des données en grammes