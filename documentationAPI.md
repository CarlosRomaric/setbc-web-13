# Documentation de l'API

## Table des matières

1. [API d'Authentification](#api-dauthentification)
2. [API des Producteurs](#api-des-producteurs)
3. [API des Achats](#api-des-achats)
4. [API des Paiements](#api-des-paiements)
5. [API des Stockages](#api-des-stockages)
6. [API des Scellés](#api-des-scellés)
7. [API des Codes Téléphone](#api-des-codes-téléphone)
8. [API des Transactions PUSH](#api-des-transactions-push)
9. [API des Certifications](#api-des-certifications)
10. [API des Années](#api-des-années)
11. [API des Statistiques](#api-des-statistiques)
12. [API des Réclamations](#api-des-réclamations)
13. [API des Informations de l'Appareil](#api-des-informations-de-lappareil)
14. [API des Informations Coopérative](#api-des-informations-coopérative)
15. [API Utilisateur](#api-utilisateur)
16. [API des Chargements](#api-des-chargements)
17. [API des Rechargements](#api-des-rechargements)
18. [API des SMS d'Achat](#api-des-sms-dachat)
19. [API des Webhooks](#api-des-webhooks)
20. [API des Archives](#api-des-archives)
21. [API des Hachages](#api-des-hachages)
22. [API des Fonctionnalités Panelys](#api-des-fonctionnalités-panelys)
23. [API des Historiques de Transactions](#api-des-historiques-de-transactions)
24. [API des Items d'Achat](#api-des-items-dachat)
25. [API des Points de Vente](#api-des-points-de-vente)
26. [API des Scellés Séries](#api-des-scellés-séries)
27. [API des Fonctions Diverses](#api-des-fonctions-diverses)

## API d'Authentification

### POST /api/v1/register
**Description**: Enregistrement d'un nouvel utilisateur.
- Reçoit: Objet JSON avec les données d'inscription (email, mot de passe, etc.)
- Retourne: Objet JSON avec les détails de l'utilisateur enregistré
```json
{
  "status": true,
  "message": "Utilisateur enregistré avec succès",
  "data": {
    "user": { ... }
  }
}
```

### POST /api/v1/login
**Description**: Connexion d'un utilisateur.
- Reçoit: Objet JSON avec email et mot de passe
- Retourne: Objet JSON avec token d'accès et informations utilisateur
```json
{
  "status": true,
  "message": "Connexion réussie",
  "data": {
    "token": "...",
    "user": { ... }
  }
}
```

### POST /api/v1/logout
**Description**: Déconnexion de l'utilisateur.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON confirmant la déconnexion
```json
{
  "status": true,
  "message": "Déconnexion réussie"
}
```

### POST /api/v1/password/forgot
**Description**: Initialisation de la réinitialisation de mot de passe.
- Reçoit: Objet JSON avec email
- Retourne: Objet JSON confirmant la demande
```json
{
  "status": true,
  "message": "Instructions envoyées à votre adresse email"
}
```

### POST /api/v1/password/change
**Description**: Changement de mot de passe.
- Reçoit: Objet JSON avec ancien mot de passe, nouveau mot de passe, confirmation
- Retourne: Objet JSON confirmant le changement
```json
{
  "status": true,
  "message": "Mot de passe changé avec succès"
}
```

### POST /api/v1/password/reset
**Description**: Réinitialisation de mot de passe.
- Reçoit: Objet JSON avec email, token, nouveau mot de passe
- Retourne: Objet JSON confirmant la réinitialisation
```json
{
  "status": true,
  "message": "Mot de passe réinitialisé avec succès"
}
```

## API des Producteurs

### GET /api/v1/farmers
**Description**: Récupération de la liste des producteurs.
- Reçoit: Token d'authentification dans les headers, paramètres de pagination optionnels
- Retourne: Objet JSON avec la liste paginée des producteurs
```json
{
  "data": [
    {
      "id": "...",
      "identifier": "...",
      "lastname": "...",
      "firstname": "...",
      "phone": "...",
      "other_phone": "...",
      "residence": "..."
    }
  ],
  "links": { ... },
  "meta": { ... },
  "success": true,
  "message": "Returned farmers list."
}
```

### POST /api/v1/farmers-synchronisation
**Description**: Synchronisation des données des producteurs.
- Reçoit: Objet JSON avec tableau de producteurs et user_id
```json
{
  "user_id": 1,
  "farmers": [
    {
      "identifier": "unique_id_1",
      "lastname": "Nom",
      "firstname": "Prénom",
      "phone": "1234567890",
      "other_phone": "0987654321",
      "residence": "Lieu de résidence",
      "numPieceIdentite": "12345",
      "birthday": "1990-01-01",
      "birth_place": "Lieu de naissance"
    }
  ]
}
```
- Retourne: Objet JSON avec résultat de la synchronisation
```json
{
  "status": "success",
  "message": "Synchronisation terminée avec succès",
  "data": {
    "created": 5,
    "updated": 3,
    "duplicates": [],
    "duplicates_count": 0
  }
}
```

### GET /api/v1/farmer/{identifier}
**Description**: Récupération des informations d'un producteur par identifiant ou téléphone.
- Reçoit: Identifiant ou numéro de téléphone en tant que paramètre d'URL
- Retourne: Objet JSON avec les détails du producteur
```json
{
  "data": {
    "id": "...",
    "identifier": "...",
    "lastname": "...",
    "firstname": "...",
    "phone": "...",
    "other_phone": "...",
    "residence": "..."
  },
  "success": true,
  "message": "Farmer information returned successfully."
}
```

### POST /api/v1/farmers/cards
**Description**: Activation/désactivation d'un producteur.
- Reçoit: Objet JSON avec identifiant et statut d'activation
```json
{
  "identifier": "unique_id_1",
  "active": true
}
```
- Retourne: Objet JSON confirmant l'action
```json
{
  "code": 200,
  "message": "Farmer was activated"
}
```

### GET /api/v1/farmers-archive
**Description**: Récupération des producteurs archivés (probablement).
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec la liste des producteurs archivés

### GET /api/v1/farmers-hash
**Description**: Récupération des hachages des producteurs (probablement pour synchronisation).
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec les hachages

## API des Achats

### GET /api/v1/purchases
**Description**: Récupération de la liste des achats.
- Reçoit: Token d'authentification dans les headers, paramètres de pagination optionnels
- Retourne: Objet JSON avec la liste paginée des achats

### POST /api/v1/purchase/store
**Description**: Enregistrement d'un nouvel achat.
- Reçoit: Objet JSON avec les détails de l'achat
- Retourne: Objet JSON confirmant l'enregistrement

### POST /api/v1/purchase
**Description**: Mise à jour d'un achat existant.
- Reçoit: Objet JSON avec les données à mettre à jour
- Retourne: Objet JSON confirmant la mise à jour

### POST /api/v1/purchase/store-verified
**Description**: Enregistrement d'un achat vérifié.
- Reçoit: Objet JSON avec les détails de l'achat vérifié
- Retourne: Objet JSON confirmant l'enregistrement

### GET /api/v1/purchase/{code}
**Description**: Récupération d'un achat par code.
- Reçoit: Code de l'achat en paramètre d'URL
- Retourne: Objet JSON avec les détails de l'achat

### GET /api/v1/purchase/{code}/remove
**Description**: Suppression d'un achat par code.
- Reçoit: Code de l'achat en paramètre d'URL
- Retourne: Objet JSON confirmant la suppression

### GET /api/v1/purchase/{id}/user
**Description**: Récupération du dernier achat d'un utilisateur.
- Reçoit: ID de l'utilisateur en paramètre d'URL
- Retourne: Objet JSON avec les détails du dernier achat

### POST /api/v1/purchase/sms/store
**Description**: Enregistrement d'un achat provenant d'un SMS.
- Reçoit: Données de l'achat provenant d'un SMS
- Retourne: Objet JSON confirmant l'enregistrement

### POST /api/v1/depotvente/store
**Description**: Enregistrement d'une vente en dépôt.
- Reçoit: Objet JSON avec les détails de la vente
- Retourne: Objet JSON confirmant l'enregistrement

### POST /api/v1/depotvente/sms
**Description**: Enregistrement d'une vente en dépôt provenant d'un SMS.
- Reçoit: Données de la vente provenant d'un SMS
- Retourne: Objet JSON confirmant l'enregistrement

### GET /api/v1/depotvente/limite
**Description**: Récupération de la limite de vente en dépôt.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec la limite

### GET /api/v1/depotvente
**Description**: Récupération de la liste des ventes en dépôt.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec la liste des ventes en dépôt

## API des Paiements

### GET /api/v1/payment-failed
**Description**: Récupération des paiements échoués.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec la liste des paiements échoués

### POST /api/v1/payment-retry
**Description**: Réessayer un paiement échoué.
- Reçoit: Objet JSON avec les détails du paiement à réessayer
- Retourne: Objet JSON confirmant la tentative de réessai

## API des Stockages

### GET /api/v1/storages
**Description**: Récupération de la liste des stockages.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec la liste des stockages

## API des Requêtes de Recharge

### POST /api/v1/recharge/request
**Description**: Création d'une requête de recharge.
- Reçoit: Objet JSON avec les détails de la recharge
- Retourne: Objet JSON confirmant la création de la requête

## API des Scellés

### GET /api/v1/scelles
**Description**: Récupération de la liste des scellés actifs.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec la liste des scellés

### GET /api/v1/scelles-archive
**Description**: Récupération des scellés archivés.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec la liste des scellés archivés

### GET /api/v1/scelles-series
**Description**: Récupération des séries de scellés.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec les séries de scellés

### GET /api/v1/scelles-series/infos
**Description**: Récupération des informations sur les séries de scellés.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec les informations des séries

### GET /api/v1/scelles-hash
**Description**: Récupération des hachages des scellés.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec les hachages des scellés

### GET /api/v1/scelles/used
**Description**: Récupération des scellés utilisés.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec la liste des scellés utilisés

## API des Codes Téléphone

### GET /api/v1/phone-code/{phone}
**Description**: Génération d'un code de vérification pour un numéro de téléphone.
- Reçoit: Numéro de téléphone en paramètre d'URL
- Retourne: Objet JSON avec le code généré (probablement)

### POST /api/v1/phone-code/verify
**Description**: Vérification d'un code de téléphone.
- Reçoit: Objet JSON avec le numéro de téléphone et le code
```json
{
  "phone": "1234567890",
  "code": "123456"
}
```
- Retourne: Objet JSON confirmant la vérification

## API des Transactions PUSH

### GET /api/v1/balance
**Description**: Récupération du solde dans le système PUSH.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec le solde

### POST /api/v1/transfer
**Description**: Effectuer un transfert dans le système PUSH.
- Reçoit: Objet JSON avec les détails du transfert
- Retourne: Objet JSON confirmant le transfert

## API des Certifications

### GET /api/v1/certifications
**Description**: Récupération de la liste des certifications.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec la liste des certifications

## API des Années

### GET /api/v1/years
**Description**: Récupération de la liste des années disponibles.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec la liste des années

## API des Utilisateurs

### GET /api/v1/me
**Description**: Récupération des informations de l'utilisateur connecté.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec les informations de l'utilisateur
```json
{
  "data": {
    "id": 1,
    "name": "Nom",
    "email": "email@example.com",
    "phone": "..."
  }
}
```

### POST /api/v1/create-delegue
**Description**: Création d'un délégué.
- Reçoit: Objet JSON avec les détails du délégué
- Retourne: Objet JSON confirmant la création

### POST /api/v1/update-delegue
**Description**: Mise à jour d'un délégué.
- Reçoit: Objet JSON avec les données à modifier
- Retourne: Objet JSON confirmant la mise à jour

## API des Statistiques

### GET /api/v1/mobile-statistics
**Description**: Récupération des statistiques mobile.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec les statistiques mobile

## API des Réclamations

### GET /api/v1/reclamations
**Description**: Récupération de la liste des réclamations.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec la liste des réclamations

### POST /api/v1/reclamations
**Description**: Création d'une nouvelle réclamation.
- Reçoit: Objet JSON avec les détails de la réclamation
- Retourne: Objet JSON confirmant la création

### GET /api/v1/reclamations/types
**Description**: Récupération des types de réclamations disponibles.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec les types de réclamations

### GET /api/v1/reclamations/{id}
**Description**: Récupération d'une réclamation spécifique.
- Reçoit: ID de la réclamation en paramètre d'URL
- Retourne: Objet JSON avec les détails de la réclamation

## API des Informations de l'Appareil

### POST /api/v1/device-info
**Description**: Enregistrement des informations d'un appareil.
- Reçoit: Objet JSON avec les détails de l'appareil
- Retourne: Objet JSON confirmant l'enregistrement

### GET /api/v1/device-info
**Description**: Récupération de la liste des informations d'appareils.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec la liste des appareils

### GET /api/v1/device-info/{id}
**Description**: Récupération des informations d'un appareil spécifique.
- Reçoit: ID de l'appareil en paramètre d'URL
- Retourne: Objet JSON avec les détails de l'appareil

## API des Informations Coopérative

### GET /api/v1/agribusinesses
**Description**: Récupération de la liste des coopératives.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec la liste des coopératives

### POST /api/v1/update-pos-id
**Description**: Mise à jour de l'ID du POS pour une coopérative.
- Reçoit: Objet JSON avec l'ID de la coopérative et le nouvel ID du POS
- Retourne: Objet JSON confirmant la mise à jour

### POST /api/v1/create-coop
**Description**: Création d'une nouvelle coopérative.
- Reçoit: Objet JSON avec les détails de la coopérative
- Retourne: Objet JSON confirmant la création

### POST /api/v1/agribusinesses/{agribusiness_id}/sealeds
**Description**: Création massive de scellés pour une coopérative.
- Reçoit: ID de la coopérative en paramètre d'URL, objet JSON avec les détails des scellés
- Retourne: Objet JSON confirmant la création

### GET /api/v1/agribusiness/sealeds
**Description**: Récupération des scellés d'une coopérative.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec les scellés de la coopérative

### POST /api/v1/status-coop
**Description**: Désactivation d'une coopérative.
- Reçoit: Objet JSON avec les détails pour désactiver la coopérative
- Retourne: Objet JSON confirmant la désactivation

## API des Chargements

### GET /api/v1/demandes-chargements
**Description**: Récupération de la liste des demandes de chargement.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec la liste des demandes

### POST /api/v1/demandes-chargements/store
**Description**: Enregistrement d'une nouvelle demande de chargement.
- Reçoit: Objet JSON avec les détails de la demande
- Retourne: Objet JSON confirmant l'enregistrement

### GET /api/v1/chargements-sidore
**Description**: Récupération des chargements Sidore.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec les chargements Sidore

### GET /api/v1/chargements-items-sidore
**Description**: Récupération des éléments des chargements Sidore.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec les éléments des chargements

### GET /api/v1/chargements/{reference}/refresh
**Description**: Actualisation d'un chargement par référence.
- Reçoit: Référence du chargement en paramètre d'URL
- Retourne: Objet JSON avec les données actualisées

### POST /api/v1/chargements/{reference}/change-status
**Description**: Changement du statut d'un chargement.
- Reçoit: Référence du chargement en paramètre d'URL, objet JSON avec le nouveau statut
- Retourne: Objet JSON confirmant le changement de statut

## API des Rechargements

### POST /api/v1/update-status-rechargement
**Description**: Mise à jour du statut d'un rechargement.
- Reçoit: Objet JSON avec les détails du rechargement et le nouveau statut
- Retourne: Objet JSON confirmant la mise à jour

## API des SMS d'Achat

### POST /api/v1/payment-offline-purchase
**Description**: Traitement d'un achat hors ligne via SMS.
- Reçoit: Données de l'achat provenant d'un SMS
- Retourne: Objet JSON confirmant le traitement

## API des Webhooks

### POST /api/v1/webhook
**Description**: Endpoint de webhook pour les notifications externes.
- Reçoit: Données provenant d'un service externe
- Retourne: Objet JSON confirmant la réception

## API des Historiques de Transactions

### GET /api/v1/purchases-sidore
**Description**: Récupération de l'historique des achats Sidore.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec l'historique des achats

### GET /api/v1/transactions-sidore
**Description**: Récupération des transactions Sidore.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec les transactions

### GET /api/v1/transactions-sans-sacs-sidore
**Description**: Récupération des transactions Sidore sans sacs.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec les transactions sans sacs

### GET /api/v1/transactions-sidore/sacs
**Description**: Récupération des sacs des transactions Sidore.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec les sacs des transactions

## API des Items d'Achat

### GET /api/v1/purchase-items
**Description**: Récupération des items d'achat archivés.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec les items d'achat archivés

### GET /api/v1/purchase-item/{code}/{storage}/status
**Description**: Récupération du statut d'un item d'achat spécifique.
- Reçoit: Code de l'item et ID du stockage en paramètres d'URL
- Retourne: Objet JSON avec le statut de l'item

## API des Fonctions Diverses

### GET /api/checkSession/{matricule}
**Description**: Vérification de la session pour un matricule.
- Reçoit: Matricule en paramètre d'URL
- Retourne: Booléen (true/false) indiquant si une session existe
```json
{
  "status": true
}
```

### POST /api/v1/update-farmer-kyc
**Description**: Mise à jour des informations KYC d'un producteur.
- Reçoit: Objet JSON avec les données KYC
- Retourne: Objet JSON avec les données reçues
```json
{
  "status": true,
  "data": { ... }
}
```

### GET /api/v1/ping
**Description**: Vérification de la disponibilité de l'API.
- Reçoit: En-tête 'date-time-app' optionnel
- Retourne: Objet JSON de confirmation
```json
{
  "code": 200,
  "message": "pong",
  "date-time-app": "2023-01-01T12:00:00Z"
}
```

### GET /api/knowledge-base
**Description**: Récupération des connaissances de base.
- Reçoit: Aucun
- Retourne: Objet JSON avec les connaissances de base

### POST /api/knowledge-base
**Description**: Enregistrement de nouvelles connaissances de base.
- Reçoit: Objet JSON avec les connaissances
- Retourne: Objet JSON confirmant l'enregistrement

### GET /api/v1/simbox
**Description**: Récupération des informations de la simbox.
- Reçoit: Token d'authentification dans les headers
- Retourne: Objet JSON avec les informations de la simbox