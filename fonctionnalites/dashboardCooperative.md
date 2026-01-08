# Fonctionnalités du tableau de bord pour les utilisateurs COOPERATIVE et COOPERATIVE-SUPERVISEUR

## Vue d'ensemble
Le tableau de bord pour les utilisateurs de type COOPERATIVE et COOPERATIVE-SUPERVISEUR (identifiés par la méthode `auth()->user()->isAgribusinessAdmin()` ou `auth()->user()->isAgribusinessAdminSupervieur()`) présente un ensemble de fonctionnalités spécifiques liées à la gestion des stocks, des transactions et des achats de produits agricoles.

## Indicateurs de stock

### Stock Campagne
- **Description** : Affiche le stock total de la campagne en tonnes
- **Élément d'interface** : Carte avec icône de balance et affichage en tonnes
- **Données affichées** : `data['total_purchase_weight']` (quantité totale achetée)
- **Chargement** : Message "Chargement en cours ..." avant affichage de la valeur réelle

### Stock réel
- **Description** : Affiche le stock réel en tonnes
- **Élément d'interface** : Carte avec une icône de sac de café
- **Données affichées** : `data['actual_stock']` (stock réel)
- **Chargement** : Message "Chargement en cours ..." avant affichage de la valeur réelle

### Stock dépôt vente
- **Description** : Affiche le stock disponible pour la vente en tonnes
- **Élément d'interface** : Carte avec icône de balance
- **Données affichées** : `data['total_purchase_weight_sale_deposit']` (quantité en dépôt de vente)
- **Chargement** : Message "Chargement en cours ..." avant affichage de la valeur réelle

### Stock Paiements en attente
- **Description** : Affiche le stock correspondant aux paiements en attente de validation
- **Élément d'interface** : Carte avec icône de balance
- **Données affichées** : `data['total_paiement_failed_weight']` (quantité avec paiements en échec)
- **Chargement** : Message "Chargement en cours ..." avant affichage de la valeur réelle

## Indicateurs de transactions

### Nombre de transactions
- **Description** : Affiche le nombre total de transactions effectuées
- **Élément d'interface** : Carte avec icône de document
- **Données affichées** : `data['total_purchase']` (nombre total d'achats)
- **Chargement** : Message "Chargement en cours ..." avant affichage de la valeur réelle

### Nombre de sacs
- **Description** : Affiche le nombre total de sacs traités
- **Élément d'interface** : Carte avec icône de sac de café
- **Données affichées** : `data['number_bags']` (nombre total de sacs)
- **Chargement** : Message "Chargement en cours ..." avant affichage de la valeur réelle

## Indicateur de stock chargé

### Stock Chargé pour campagne en cours
- **Description** : Affiche le stock total chargé pour la campagne en cours en tonnes
- **Élément d'interface** : Carte avec icône de balance et de sac
- **Données affichées** : `data['total_loaded_stock']` (stock total chargé)
- **Chargement** : Message "Chargement en cours ..." avant affichage de la valeur réelle

## Graphiques

### Graphique de quantité de produits achetés
- **Description** : Diagramme montrant l'évolution de la quantité de produits achetés
- **Élément d'interface** : Div avec ID `chart-1` de hauteur 400px
- **Données affichées** : Courbe d'évolution des achats

### Graphique de montants dépensés
- **Description** : Diagramme montrant l'évolution des montants dépensés
- **Élément d'interface** : Div avec ID `chart` de hauteur 400px
- **Données affichées** : Courbe d'évolution des dépenses

## Restrictions d'accès
- Les fonctionnalités décrites ci-dessus sont accessibles uniquement aux utilisateurs dont le type est COOPERATIVE ou COOPERATIVE-SUPERVISEUR
- La condition d'accès est vérifiée par la méthode `auth()->user()->isAgribusinessAdmin()` ou `auth()->user()->isAgribusinessAdminSupervieur()`
- Les utilisateurs de type ADG n'ont pas accès à certaines fonctionnalités (indiqué par la condition `@if(auth()->user()->type!="ADG")`)

## Éléments d'interface
- Design responsive avec une disposition en grille (grid)
- Utilisation de cartes (cards) avec ombres et bordures arrondies
- Icônes SVG pour représenter visuellement chaque indicateur
- Messages de chargement dynamiques avant l'affichage des données réelles
- Affichage des valeurs en tonnes (T) pour les indicateurs de stock
- Utilisation de couleurs spécifiques (vert foncé #063844 et vert clair #768801) pour l'identité visuelle