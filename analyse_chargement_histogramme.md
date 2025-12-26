# Analyse de l'ajout d'un histogramme pour les chargements

## Objectif
Ajouter un histogramme en pointillés pour les chargements sur le même graphe que les achats

## Données disponibles
- Table `chargements` : Informations générales sur les chargements
- Table `chargement_items` : Détails des chargements avec poids (weight)
- Relations : Chargement->hasMany(ChargementItem), Chargement->belongsTo(Year)

## Logique à implémenter
1. Récupérer les données de chargement par mois
2. Calculer le poids total chargé par mois
3. Ajouter cette série de données au graphique existant
4. Utiliser un style en pointillés pour distinguer les chargements des achats

## Modifications nécessaires
1. Dans la méthode getEvolutionData() :
   - Ajouter une requête pour récupérer les chargements par mois
   - Ajouter une série de données supplémentaire pour les chargements
   - Configurer un style en pointillés pour cette série

## Style pour l'histogramme des chargements
- Utiliser un motif en pointillés (dashed line)
- Choisir une couleur distincte pour différencier des séries d'achats
- Peut-être ajouter une légende "Chargements" ou "Quantité chargée"

## Intégration avec les données existantes
- Les chargements doivent être sur le même axe Y que les achats (poids en tonnes)
- Les données de chargement doivent être alignées avec les mêmes mois que les achats
- Le graphique devrait montrer à la fois les achats par type et les chargements