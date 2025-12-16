# Courbe d'Évolution des Types d'Achats

## Description
Cette fonctionnalité permet de visualiser l'évolution des différents types d'achats (EN LIGNE vs HORS LIGNE) au cours de la campagne en cours.

## Fonctionnalités
- Affichage d'un graphique en courbes montrant l'évolution mensuelle
- Données segmentées par type d'achat (ONLINE/OFFLINE)
- Poids total affiché en tonnes
- Période correspondant à la campagne active (année avec state = 1)

## Accès
- URL: `/purchase-evolution`
- Données API: `/purchase-evolution/data`

## Données affichées
- Axe X : Mois de la campagne
- Axe Y : Poids total en tonnes
- Séries : 
  - ACHATS EN LIGNE (origin = 'ONLINE')
  - ACHATS HORS LIGNE (origin = 'OFFLINE')

## Logique de calcul
1. Récupération de la campagne active (année avec `state = 1`)
2. Filtrage des achats dans la période (de `year_start_at` à `year_end_at`)
3. Agrégation des poids par mois et par type d'achat
4. Conversion des poids en tonnes (poids en grammes / 1000)
5. Formatage des données pour Chart.js

## Structure du code
- Contrôleur : `app/Http/Controllers/Admin/PurchaseEvolutionController.php`
- Vue : `resources/views/backend/purchase/evolution.blade.php`
- Routes : `routes/web.php`