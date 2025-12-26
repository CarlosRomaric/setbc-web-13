# Analyse du Composant PurchaseEvolutionChart.php

## État Actuel
Le composant affiche 4 types d'achats :
1. PAIEMENT_EFFECTUE → "PAIEMENT EFFECTUÉ"
2. DEPOT_VENTE → "DEPOT VENTE"
3. VENTE_DIRECTE → "VENTE DIRECTE"
4. PAIEMENT_NON_EFFECTUE → "PAIEMENT NON EFFECTUÉ"

## Modifications Demandées
Garder uniquement :
1. Paiement Effectué (PAIEMENT_EFFECTUE)
2. Dépôt ventes non réglées (correspondrait à DEPOT_VENTE avec statut non payé)
3. Paiement en attente (PAIEMENT_NON_EFFECTUE)

## États à conserver
- PAIEMENT_EFFECTUE (statut 'PAYE') → "Paiement Effectué"
- DEPOT_VENTE avec statut non payé → "Dépôt ventes non réglées"
- PAIEMENT_NON_EFFECTUE (statut 'IMPAYE' ou NULL) → "Paiement en attente"

## États à supprimer
- VENTE_DIRECTE → "VENTE DIRECTE"

## Logique de classification à modifier
Actuellement :
```sql
CASE
    WHEN depotventes.id IS NOT NULL AND purchases.status = 'PAYE' THEN 'DEPOT_VENTE'
    WHEN depotventes.id IS NOT NULL AND (purchases.status = 'IMPAYE' OR purchases.status IS NULL OR purchases.status = '') THEN 'PAIEMENT_NON_EFFECTUE'
    WHEN purchases.status = 'PAYE' THEN 'PAIEMENT_EFFECTUE'
    WHEN paiement_failed.id IS NOT NULL AND purchases.status = 'IMPAYE' THEN 'VENTE_DIRECTE'
    WHEN purchases.status = 'IMPAYE' THEN 'PAIEMENT_NON_EFFECTUE'
    ELSE 'VENTE_DIRECTE'
END as type_achat
```

À modifier pour :
```sql
CASE
    WHEN purchases.status = 'PAYE' THEN 'PAIEMENT_EFFECTUE'
    WHEN depotventes.id IS NOT NULL AND (purchases.status = 'IMPAYE' OR purchases.status IS NULL OR purchases.status = '') THEN 'DEPOT_VENTE_NON_REGLEE'
    WHEN (purchases.status = 'IMPAYE' OR purchases.status IS NULL OR purchases.status = '') THEN 'PAIEMENT_EN_ATTENTE'
    ELSE 'PAIEMENT_EN_ATTENTE'
END as type_achat
```

## Nouvelle configuration
Types d'achats à afficher :
- 'PAIEMENT_EFFECTUE' => 'Paiement Effectué'
- 'DEPOT_VENTE_NON_REGLEE' => 'Dépôt ventes non réglées'
- 'PAIEMENT_EN_ATTENTE' => 'Paiement en attente'

## Couleurs à ajuster
- 'PAIEMENT_EFFECTUE' => ['bg' => 'rgba(75, 192, 192, 0.2)', 'border' => 'rgba(75, 192, 192, 1)']
- 'DEPOT_VENTE_NON_REGLEE' => ['bg' => 'rgba(255, 206, 86, 0.2)', 'border' => 'rgba(255, 206, 86, 1)']
- 'PAIEMENT_EN_ATTENTE' => ['bg' => 'rgba(255, 99, 132, 0.2)', 'border' => 'rgba(255, 99, 132, 1)']