# Analyse de la modification du graphique de chargements

## Objectif
- Afficher les chargements uniquement avec des points pour les différents pics
- Afficher la date et le poids au survol de chaque point

## Problème technique
- La structure actuelle agrège les chargements par mois
- Pour afficher des points individuels avec des dates spécifiques, il faut une structure différente

## Solution proposée
1. Modifier la requête pour récupérer les chargements individuels
2. Adapter la structure de données pour Chart.js
3. Créer une logique pour afficher les dates au survol

## Structure de données modifiée
- Au lieu d'agréger par mois, conserver chaque chargement avec sa date
- Utiliser une structure qui permet d'afficher des points à des positions spécifiques
- Associer les informations de date et de poids à chaque point

## Contraintes
- Chart.js affiche les données sous forme de série continue
- Pour des points individuels avec des dates spécifiques, il faut peut-être utiliser un format différent
- L'infobulle devra être personnalisée pour afficher les détails

## Approche finale
- Garder la somme mensuelle pour l'affichage principal
- Ajouter des données supplémentaires pour les infobulles
- Utiliser une fonction de tooltip personnalisée dans le frontend