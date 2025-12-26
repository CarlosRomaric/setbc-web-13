# Analyse de la structure du graphique pour les chargements individuels

## Problème
- Le graphique actuel est structuré par mois (12 points pour les 12 mois)
- Nous voulons afficher des chargements individuels avec leurs dates exactes
- Les chargements peuvent se produire à plusieurs dates différentes dans un même mois

## Solution technique
1. Changer la structure du graphique pour utiliser des dates spécifiques au lieu des mois
2. Créer des axes X qui peuvent gérer des dates spécifiques
3. Adapter les données pour que les achats soient aussi alignés sur les dates

## Approche
- Utiliser une structure de données qui combine les dates des chargements avec les données agrégées par mois
- Créer des points pour les chargements individuels
- Adapter le graphique pour gérer cette structure hybride

## Contraintes
- Le graphique doit toujours montrer les tendances mensuelles des achats
- Les chargements individuels doivent être superposés sur la même structure
- Les dates des chargements doivent être visibles dans les infobulles