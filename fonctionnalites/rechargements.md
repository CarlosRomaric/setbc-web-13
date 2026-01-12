# Fonctionnalités de l'onglet Rechargements (Banque) pour les utilisateurs COOPERATIVE et COOPERATIVE-SUPERVISEUR

## Vue d'ensemble
L'onglet "Rechargements" permet aux utilisateurs de type COOPERATIVE et COOPERATIVE-SUPERVISEUR de gérer les rechargements bancaires de leurs comptes. L'accès se fait via le menu "Rechargements" dans le menu principal, puis en sélectionnant "Banque" qui pointe vers la route `backend.rechargements.show` (chemin `/rechargements/historique`).

## Composants principaux
- **Contrôleur** : `RechargementController` (méthode `show`)
- **Vue principale** : `backend.rechargement.show`
- **Composants Livewire** : 
  - `RechargementTable` : Affichage de la liste des rechargements
  - `DropdownStatusComponent` : Filtre par statut
  - `CreateRechargement` : Formulaire de création de rechargement (modal)

## Fonctionnalités disponibles

### 1. Historique des demandes
- Affichage paginé des demandes de rechargement bancaire
- Colonnes affichées :
  - REFERENCE : Numéro de référence de la demande
  - Libellé : Description de la demande
  - Montant : Montant du rechargement avec indication "FCFA"
  - Initiateur : Nom de la personne ayant initié la demande
  - Statut : "EN ATTENTE" ou "TRAITE"
  - Date de la demande : Date et heure de création de la demande
  - Date de traitement : Date et heure de traitement (seulement affichée si le statut n'est pas "EN ATTENTE")
  - Pièce jointe : Lien de téléchargement du justificatif
  - Actions : Bouton pour faire une réclamation

### 2. Filtrage et recherche
- Filtre par statut : "Tout", "En attente", "Traité"
- Filtre par date de début et date de fin
- Recherche textuelle sur le titre, la référence, le montant, l'auteur et la date

### 3. Export de données
- Possibilité d'exporter les données des rechargements en format Excel
- Le bouton d'export est accessible via les actions groupées
- Les données exportées incluent :
  - Intitulé
  - Initiateur
  - Montant (FCFA)
  - Statut
  - Date de la demande

### 4. Création de demande de rechargement
- Bouton "Demander rechargement" pour ouvrir un formulaire modal
- Champs du formulaire :
  - Autor (automatique : nom de l'utilisateur connecté)
  - Référence (générée automatiquement)
  - Titre : Libellé de la demande
  - Montant : Montant à recharger
  - Délégation : Sélectionnée automatiquement
  - Localité : Lieu de la transaction
  - Banque : Sélection parmi les banques disponibles
  - Pièce jointe : Justificatif à télécharger (formats acceptés : taille max 20MB)

### 5. Obtention d'un RIB
- Bouton "Obtenir un RIB" pour ouvrir un formulaire modal
- Permet d'obtenir les coordonnées bancaires pour effectuer le virement

## Spécificités pour les utilisateurs COOPERATIVE et COOPERATIVE-SUPERVISEUR

### Accès aux données
- Les utilisateurs n'ont accès qu'aux rechargements liés à leur coopérative
- Les données sont filtrées automatiquement selon l'agribusiness de l'utilisateur
- Les rechargements de type "BANQUE" sont affichés (ou sans type défini)

### Statuts des demandes
- **PENDING** : Demande en attente de traitement
- **TOP UP DONE** : Rechargement effectué avec succès
- **TOP UP FAILED** : Rechargement échoué

### Sécurité
- Utilisation de jetons et d'authentification pour les appels API
- Validation des fichiers joints (type, taille)
- Envoi d'email de notification aux administrateurs lors de la création d'une demande

## Processus de rechargement
1. L'utilisateur crée une demande via le formulaire modal
2. Une pièce jointe (justificatif de virement) est requise
3. La demande est envoyée par email aux administrateurs
4. Le système envoie la demande à l'API de recharge
5. L'état de la demande est mis à jour (EN ATTENTE / TRAITE)

## Fonctionnalités techniques
- Mise à jour en temps réel via Livewire
- Gestion des filtres persistants
- Système de cache pour les données
- Validation des données côté serveur et client
- Messages d'alerte interactifs via le package `jantinnerezo/livewire-alert`
- Intégration avec des services externes (API de recharge, S3 AWS)

## Navigation
- Intégration dans le menu principal du backend
- Lien direct dans le menu latéral : "Rechargements" > "Banque"
- Interface accessible via la route `/backend/rechargements/historique`
- Boutons d'action pour créer une nouvelle demande ou obtenir un RIB