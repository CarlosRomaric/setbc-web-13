# Fonctionnalités des notifications pour les utilisateurs COOPERATIVE et COOPERATIVE-SUPERVISEUR

## Vue d'ensemble
Le système de notifications pour les utilisateurs de type COOPERATIVE et COOPERATIVE-SUPERVISEUR (identifiés par la méthode `isAgribusinessAdmin()` ou `isAgribusinessAdminSupervieur()`) permet de gérer les alertes liées aux demandes de rechargements des délégués. Ces notifications sont accessibles via l'onglet "Alertes" dans l'interface backend.

## Types d'alertes

### 1. Alertes de demande de rechargements
- **Accès** : `/backend/alerts` via la route `alerts.index`
- **Composant principal** : `AlertTable` (composant Livewire)
- **Vue** : `backend.alert.index` qui inclut `livewire.alert.index` qui affiche `livewire.alert.alert-table`

#### Fonctionnalités :
- **Liste des alertes** : Affichage paginé des demandes de rechargements des délégués au responsables de coopératives avec recherche et filtrage
- **Colonnes affichées** :
  - Coopérative/Acheteur : Nom de la coopérative ou acheteur
  - Message : Contenu de la notification concernant la demande de rechargement
  - Statut : "En attente", "Validée" ou "Refusée"
  - Date de commande : Date et heure de création de la demande
  - Actions : Bouton pour traiter la demande de rechargement

- **Filtres disponibles** :
  - Recherche textuelle (sur le message et le nom de la coopérative)
  - Filtre par date de début
  - Filtre par date de fin

- **Fonctionnalité d'export** :
  - Export vers Excel des données filtrées
  - Formulaire modal pour spécifier l'email de destination
  - Sélection de la période (date de début et date de fin)
  - Traitement asynchrone via job (ExportAlertDataJob)

- **Traitement des demandes de rechargement** :
  - Bouton "Traiter la demande" pour les alertes en attente
  - Lien vers `/backend/alerts/{alert}/treaty` avec paramètre `state`
  - Permet de valider ou refuser la demande de rechargement (state = 0 pour en attente, 1 pour validée, 3 pour refusée)

### 2. Alertes d'activation
- **Accès** : `/backend/alerts/activation` via la route `alerts.activation`
- **Composant principal** : `AlertActivation` (composant Livewire)
- **Vue** : `backend.alert.activation` qui inclut `livewire.alert.alert-activation`

#### Fonctionnalités :
- **Liste des demandes d'activation** : Affichage des utilisateurs en attente d'activation
- **Colonnes affichées** :
  - Nom : Nom de l'utilisateur
  - Prénom : Prénom de l'utilisateur
  - Coopérative/Acheteur : Sigle de la coopérative associée
  - Téléphone Coop. : Numéro de téléphone de la coopérative
  - Date demande : Date et heure de la demande
  - Actions : Bouton pour activer/désactiver l'utilisateur

- **Filtres disponibles** :
  - Recherche textuelle (sur référence, nom, prénom, email, téléphone, nom d'utilisateur, sigle de coopérative)
  - Filtre par date de début
  - Filtre par date de fin

- **Fonctionnalité d'export** :
  - Export vers Excel des données d'activation
  - Formulaire modal pour spécifier l'email de destination
  - Traitement asynchrone via job

- **Gestion des activations** :
  - Possibilité d'activer/désactiver un utilisateur via un bouton d'action
  - Lien vers `/backend/users/{user}/status` pour changer le statut

## Interface utilisateur

### Tableau de données
- Utilisation du package `rappasoft/laravel-livewire-tables` pour une interface riche
- Pagination automatique
- Tri possible sur certaines colonnes
- Recherche en temps réel
- Sélection multiple pour les actions groupées

### Modales
- Fenêtres modales pour les opérations d'export
- Formulaire de validation pour les données d'export
- Indicateurs de chargement pendant les opérations asynchrones

## Sécurité et permissions
- Accès restreint aux utilisateurs de type COOPERATIVE et COOPERATIVE-SUPERVISEUR
- Utilisation des méthodes `isAgribusinessAdmin()` et `isAgribusinessAdminSupervieur()` pour la vérification des droits
- Les utilisateurs doivent être authentifiés pour accéder aux fonctionnalités

## Fonctionnalités techniques
- Mise à jour en temps réel via Livewire
- Gestion des filtres persistants
- Export asynchrone via jobs pour ne pas bloquer l'interface
- Validation des données côté serveur et client
- Messages d'alerte interactifs via le package `jantinnerezo/livewire-alert`

## Navigation
- Intégration dans le menu principal du backend
- Onglets distincts pour les différentes catégories d'alertes
- Interface responsive adaptée à différents types d'écrans

## Rôle spécifique pour les responsables de coopératives
- Les responsables de coopératives reçoivent les notifications concernant les demandes de rechargements faites par les délégués
- Ils peuvent valider ou refuser ces demandes via l'interface d'alertes
- L'historique des décisions est conservé pour traçabilité