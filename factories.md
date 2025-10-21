# Plan Détaillé des Factories Laravel

Ce document décrit toutes les factories nécessaires pour l'application SETBC, basées sur les migrations et la documentation API.

## Factories Existantes

Actuellement, l'application dispose des factories suivantes :
- UserFactory
- FarmerFactory (améliorée avec noms ivoiriens)
- AgribusinessFactory
- YearFactory

## Formats d'Entrée et de Traitement des Données

À partir de l'analyse des contrôleurs API, voici les formats d'entrée et traitements identifiés :

### Synchronisation des Producteurs
**API Endpoint :** `/api/v1/farmers-synchronisation`
**Format d'entrée :**
```json
{
  "user_id": "uuid",
  "farmers": [
    {
      "identifier": "string",
      "lastname": "string",
      "firstname": "string",
      "phone": "string (10 chiffres)",
      "other_phone": "string (10 chiffres) optionnel",
      "residence": "string",
      "numPieceIdentite": "string optionnel",
      "birthday": "date (Y-m-d) optionnel",
      "birth_place": "string optionnel"
    }
  ]
}
```

### Enregistrement des Achats
**API Endpoint :** `/api/v1/purchase/store`
**Format d'entrée :**
```json
{
  "id": "string (identifiant unique)",
  "phone": "string",
  "farmer_id": "string (optionnel)",
  "speculation_name": "string (Cacao, Café, etc.)",
  "amount_push": "int",
  "latitude": "double optionnel",
  "longitude": "double optionnel",
  "type": "string optionnel",
  "weights": "[{\"code\": \"string\", \"weight\": \"double\"}]" // JSON array
  "certifications": "string optionnel"
}
```

**Traitement :** 
- Génération d'une référence aléatoire pour l'achat
- Vérification de l'existence du producteur
- Création de Purchase et PurchaseItems
- Appel au service de transfert PUSH
- Envoi de SMS de confirmation

### Gestion des Scellés
**API Endpoint :** `/api/v1/scelles/{code}`
**Traitement :**
- Vérification du statut du scellé (USED/NO USED)
- Vérification de l'appartenance à la coopérative
- Récupération des informations d'achat liées
- Mise à jour de la relation avec le chargement pour les magasiniers

### Gestion des Rechargements
**API Endpoint :** `/api/v1/update-status-rechargement`
**Format d'entrée :**
```json
{
  "reference": "string",
  "status": "string",
  "pos_id": "string (optionnel)",
  "transaction_id": "string (optionnel)",
  "amount": "double (optionnel)",
  "date": "string (optionnel)"
}
```

## Factories à Créer

### 1. AgribusinessSignFactory
**Modèle associé :** `AgribusinessSign`
**Champs :**
- id (uuid)
- agribusiness_id (uuid) - relation avec Agribusiness
- delegue_id (uuid) - relation avec User
- firstname
- lastname
- phone
- phone_pca (nouveau champ découvert dans le code)
- email
- role
- managerfirstname
- managerlastname
- managerfistname (erreur de frappe dans le code original)
- created_at
- updated_at

### 2. BuyerFactory
**Modèle associé :** `Buyer`
**Champs :**
- id (uuid)
- type
- name (optionnel)
- commercial_register (optionnel)
- address (optionnel)
- email (optionnel)
- created_year (optionnel)
- firstname
- lastname
- phone
- departement
- delegation_id (uuid) - relation avec Delegation
- status (par défaut 1)
- created_at
- updated_at

### 3. CertificationFactory
**Modèle associé :** `Certification`
**Champs :**
- id (uuid)
- name
- created_at
- updated_at

### 4. ChargementFactory
**Modèle associé :** `Chargement`
**Champs :**
- id (uuid)
- reference
- status
- agribusiness_id (uuid) - relation avec Agribusiness
- user_id (uuid) - relation avec User
- quantity (nouveau champ découvert dans le code)
- created_at
- updated_at

### 5. ChargementItemFactory
**Modèle associé :** `ChargementItem`
**Champs :**
- id (uuid)
- chargement_id (uuid) - relation avec Chargement
- purchase_item_id (uuid) - relation avec PurchaseItem
- sealed_id (uuid) - relation avec Sealed
- storage_id (uuid) - relation avec Storage
- user_id (uuid) - relation avec User
- weight
- created_at
- updated_at

### 6. CityFactory
**Modèle associé :** `City`
**Champs :**
- id (uuid)
- name
- created_at
- updated_at

### 7. DelegationFactory
**Modèle associé :** `Delegation`
**Champs :**
- id (uuid)
- name
- delegation_name (nouveau champ découvert dans le code)
- created_at
- updated_at

### 8. DepartementFactory
**Modèle associé :** `Departement`
**Champs :**
- id (uuid)
- name
- created_at
- updated_at

### 9. DeviceInfoFactory
**Modèle associé :** `DeviceInfo`
**Champs :**
- id (uuid)
- user_id (uuid) - relation avec User
- device_name
- device_model
- os_version
- app_version
- fcm_token
- created_at
- updated_at

### 10. DepotVenteFactory
**Modèle associé :** `DepotVente`
**Champs :**
- id (uuid)
- reference
- user_id (uuid) - relation avec User
- farmer_id (uuid) - relation avec Farmer
- amount
- status
- created_at
- updated_at

### 11. PlotFactory
**Modèle associé :** `Plot`
**Champs :**
- id (uuid)
- name
- surface
- farmer_id (uuid) - relation avec Farmer
- created_at
- updated_at

### 12. LotFactory
**Modèle associé :** `Lot`
**Champs :**
- id (uuid)
- name
- agribusiness_id (uuid) - relation avec Agribusiness
- departement_id (uuid) - relation avec Departement
- created_at
- updated_at

### 13. MonitoringActivityFactory
**Modèle associé :** `MonitoringActivity`
**Champs :**
- id (uuid)
- activity_type
- description
- date
- user_id (uuid) - relation avec User
- farmer_id (uuid) - relation avec Farmer
- created_at
- updated_at

### 14. OperationsDelegueFactory
**Modèle associé :** `OperationsDelegue`
**Champs :**
- id (uuid)
- delegue_id (uuid) - relation avec User
- operation_type
- reference
- amount
- status
- created_at
- updated_at

### 15. PaiementFailedFactory
**Modèle associé :** `PaiementFailed`
**Champs :**
- id (uuid)
- pos_id
- sender
- receiver
- amount
- type (ONLINE, OFFLINE)
- reference
- reason
- user_id (uuid) - relation avec User
- status
- created_at
- updated_at

### 16. PermissionFactory
**Modèle associé :** `Permission`
**Champs :**
- id (uuid)
- name
- display_name
- description
- created_at
- updated_at

### 17. PhoneCodeFactory
**Modèle associé :** `PhoneCode`
**Champs :**
- id (uuid)
- phone
- code
- expiry_date
- created_at
- updated_at

### 18. PurchaseContentieuxFactory
**Modèle associé :** `PurchaseContentieux`
**Champs :**
- id (uuid)
- code
- comment
- user_id (uuid) - relation avec User
- created_at
- updated_at

### 19. PurchaseSmsFactory
**Modèle associé :** `PurchaseSms`
**Champs :**
- id (uuid)
- reference
- purchase_id (uuid) - relation avec Purchase
- reference_panelys (nouveau champ découvert dans le code)
- status
- created_at
- updated_at

### 20. QuotaFactory
**Modèle associé :** `QuotaFarmer`
**Champs :**
- id (uuid)
- farmer_id (uuid) - relation avec Farmer
- year_id (uuid) - relation avec Year
- quota_value
- used_value
- created_at
- updated_at

### 21. RechargementFactory
**Modèle associé :** `Rechargement`
**Champs :**
- id (string)
- reference (optionnel)
- user_id (uuid) - relation avec User
- autor
- date
- title
- amount
- supply_amount (optionnel)
- pj
- status
- type (BANQUE, POS)
- visible (1 ou 0)
- locality (optionnel)
- bank (optionnel)
- created_at
- updated_at

### 22. ReclamationFactory
**Modèle associé :** `Reclamations`
**Champs :**
- id (uuid)
- user_id (uuid) - relation avec User
- farmer_id (uuid) - relation avec Farmer
- type
- description
- status
- created_at
- updated_at

### 23. RechargeRequestFactory
**Modèle associé :** `RechargeRequest`
**Champs :**
- id (uuid)
- user_id (uuid) - relation avec User
- amount
- status
- created_at
- updated_at

### 24. RoleFactory
**Modèle associé :** `Role`
**Champs :**
- id (uuid)
- name
- display_name
- description
- created_at
- updated_at

### 25. SealedBadgeFactory
**Modèle associé :** `SealedBadge`
**Champs :**
- id (uuid)
- name
- created_at
- updated_at

### 26. SealedFactory
**Modèle associé :** `Sealed`
**Champs :**
- id (uuid)
- code (optionnel)
- statut (USED, NO USED)
- lot_id (uuid) - relation avec Lot
- sealed_badge_id (uuid) - relation avec SealedBadge
- created_at
- updated_at

### 27. SimboxFactory
**Modèle associé :** `Simbox`
**Champs :**
- id (uuid)
- name
- phone_number
- status
- created_at
- updated_at

### 28. SpeculationFactory
**Modèle associé :** `Speculation`
**Champs :**
- id (string)
- speculation_name (nouveau champ découvert dans le code)
- created_at
- updated_at

### 29. StorageUserFactory
**Modèle associé :** `StorageUser`
**Champs :**
- id (uuid)
- user_id (uuid) - relation avec User
- storage_id (uuid) - relation avec Storage
- created_at
- updated_at

### 30. UserStorageFactory
**Modèle associé :** `UserStorage`
**Champs :**
- id (uuid)
- user_id (uuid) - relation avec User
- storage_id (uuid) - relation avec Storage
- created_at
- updated_at

### 31. VerifiedPurchaseFactory
**Modèle associé :** `VerifiedPurchase`
**Champs :**
- id (uuid)
- purchase_id (uuid) - relation avec Purchase
- reference
- verification_data
- status
- created_at
- updated_at

### 32. VerifiedPurchaseItemFactory
**Modèle associé :** `VerifiedPurchaseItem`
**Champs :**
- id (uuid)
- verified_purchase_id (uuid) - relation avec VerifiedPurchase
- purchase_item_id (uuid) - relation avec PurchaseItem
- created_at
- updated_at

### 33. YearStatFactory
**Modèle associé :** `YearStat`
**Champs :**
- id (uuid)
- year_id (uuid) - relation avec Year
- farmer_count
- purchase_count
- total_amount
- created_at
- updated_at

### 34. FarmerSyncFactory
**Modèle associé :** `FarmerSync`
**Champs :**
- id (uuid)
- user_id (uuid) - relation avec User
- farmer_id (uuid) - relation avec Farmer
- action (created, updated)
- synced_at
- created_at
- updated_at

### 35. KnowledgeFactory
**Modèle associé :** `Knowledge`
**Champs :**
- id (uuid)
- title
- content
- category
- created_at
- updated_at

### 36. OrderFactory
**Modèle associé :** `Order`
**Champs :**
- id (uuid)
- reference
- user_id (uuid) - relation avec User
- farmer_id (uuid) - relation avec Farmer
- amount
- status
- created_at
- updated_at

### 37. SubPrefectureFactory
**Modèle associé :** `SubPrefecture`
**Champs :**
- id (uuid)
- name
- departement_id (uuid) - relation avec Departement
- created_at
- updated_at

### 38. AuthenticationLogFactory
**Modèle associé :** `AuthenticationLog`
**Champs :**
- id (uuid)
- user_id (uuid) - relation avec User
- login_time
- logout_time
- ip_address
- device_info
- created_at
- updated_at

### 39. AlertFactory
**Modèle associé :** `Alert`
**Champs :**
- id (uuid)
- title
- message
- type
- user_id (uuid) - relation avec User
- is_read
- created_at
- updated_at

### 40. AgribusinessSealedFactory
**Modèle associé :** `AgribusinessSealed`
**Champs :**
- id (uuid)
- agribusiness_id (uuid) - relation avec Agribusiness
- sealed_id (uuid) - relation avec Sealed
- assigned_by (uuid) - relation avec User
- assigned_at
- created_at
- updated_at

### 41. JobFactory
**Modèle associé :** `Job`
**Champs :**
- id (uuid)
- queue
- payload
- attempts
- reserved_at
- available_at
- created_at

### 42. JobBatchFactory
**Modèle associé :** `JobBatch`
**Champs :**
- id (uuid)
- name
- total_jobs
- pending_jobs
- failed_jobs
- failed_job_ids
- options
- created_at
- finished_at

### 43. FailedJobFactory
**Modèle associé :** `FailedJob`
**Champs :**
- id (uuid)
- connection
- queue
- payload
- exception
- failed_at

### 44. DashboardFactory
**Modèle associé :** `Dashboard`
**Champs :**
- id (uuid)
- name
- configuration
- user_id (uuid) - relation avec User
- created_at
- updated_at

### 45. PurchaseItemFactory (Nouveau)
**Modèle associé :** `PurchaseItem`
**Champs :**
- id (uuid)
- purchase_id (uuid) - relation avec Purchase
- code
- weight
- amount
- created_at
- updated_at

### 46. StorageFactory (Nouveau)
**Modèle associé :** `Storage`
**Champs :**
- id (uuid)
- agribusiness_id (uuid) - relation avec Agribusiness
- buyer_id (uuid) - relation avec Buyer
- name
- description (optionnel)
- town
- created_at
- updated_at

### 47. PurchaseFactory (Nouveau)
**Modèle associé :** `Purchase`
**Champs :**
- id (uuid)
- reference
- farmer_id (uuid) - relation avec Farmer
- user_id (uuid) - relation avec User
- amount_push
- latitude (optionnel)
- longitude (optionnel)
- origin (ONLINE, OFFLINE)
- type (optionnel)
- year_id (uuid) - relation avec Year
- reference_synchro (optionnel)
- status (optionnel)
- certifications (optionnel)
- cash_amount (optionnel)
- setbc_reference (optionnel)
- date_paiement (optionnel)
- hash (optionnel)
- total_weight (optionnel)
- created_at
- updated_at

### 48. VerifiedPurchaseItemFactory (Nouveau)
**Modèle associé :** `VerifiedPurchaseItem`
**Champs :**
- id (uuid)
- verified_purchase_id (uuid) - relation avec VerifiedPurchase
- purchase_item_id (uuid) - relation avec PurchaseItem
- created_at
- updated_at

## Relations à Considérer

Lors de la création de ces factories, veillez à gérer correctement les relations :
- Les relations One-to-Many (belongsTo/hasMany)
- Les relations Many-to-Many (belongsToMany)
- Les relations One-to-One (hasOne/belongsTo)

## Étapes de Priorité Élevée

1. PurchaseFactory et PurchaseItemFactory
2. AgribusinessSignFactory
3. BuyerFactory
4. ChargementFactory et ChargementItemFactory
5. SealedFactory et AgribusinessSealedFactory
6. RechargementFactory
7. ReclamationFactory
8. DeviceInfoFactory
9. PaiementFailedFactory
10. FarmerSyncFactory

## Remarques Spécifiques

1. **Sécurité et Validation:** Les APIs utilisent des validations rigoureuses, notamment pour les numéros de téléphone (10 chiffres), les formats de dates variés, et les contrôles d'unicité.

2. **Gestion des Doublons:** Le système met en place une vérification préalable des doublons pour les numéros de téléphone dans diverses tables avant l'insertion.

3. **Intégration avec PUSH:** Les paiements utilisent un service externe PUSH pour les transferts d'argent, avec mise en place d'une queue de traitement asynchrone.

4. **Système de Référence:** L'application utilise des systèmes de référence générés aléatoirement (ex: P-XXX-XXX pour les achats) avec des vérifications d'unicité.

5. **Gestion des Statuts:** Les objets ont des statuts distincts (PAYE, IMPAYE pour les achats; USED, NO USED pour les scellés; etc.) qui influent sur leur traitement.

6. **Traitement Asynchrone:** L'application utilise des Jobs Laravel pour traiter des opérations longues comme la synchronisation des producteurs ou la vérification des achats.

7. **Journalisation:** Des logs sont effectués à différents niveaux pour tracer l'activité et les erreurs.

8. **Système de Cache Redis:** Utilisé pour stocker temporairement des informations comme les achats en attente (achats:ID) ou les scellés assignés à un chargement (chrg:REFERENCE).