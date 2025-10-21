# Harmonisation des fonctionnalités d'export Excel

Ce document présente l'état d'avancement de l'harmonisation des fonctionnalités d'export Excel dans les composants Livewire du projet SETBC.

## Objectif de l'harmonisation

L'objectif est d'harmoniser la fonctionnalité d'export Excel dans tous les composants Livewire en :

-   Ajoutant la possibilité de filtrer par dates (startDate et endDate)
-   Implementant la validation d'email et de dates avec gestion des erreurs
-   Mettant à jour les jobs pour supporter le filtrage par date
-   Améliorant la gestion de la mémoire en utilisant `lazy()` au lieu de `chunk()`
-   Alignant les composants avec le même schéma que les composants existants

## État d'avancement

### ✅ Déjà harmonisés

1. **PaiementFailed** (`app/Http/Livewire/PaiementFailed/`)

    - `PaiementFailedTable.php` - ✅ Harmonisé
    - `PaiementFailedExcel.php` - ✅ Harmonisé
    - `ExportPaiementFailedDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

2. **Agribusiness** (`app/Http/Livewire/Agribusiness/`)

    - `AgribusinessTable.php` - ✅ Harmonisé
    - `AgribusinessExcel.php` - ✅ Harmonisé
    - `ExportAgribusinessDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

3. **FarmerPreRegister** (`app/Http/Livewire/FarmerPreRegister/`)

    - `FarmerPreRegisterTable.php` - ✅ Harmonisé
    - `FarmerPreRegisterExcel.php` - ✅ Harmonisé
    - `FarmerPreRegisterExcelJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

4. **FarmerImpacted** (`app/Http/Livewire/FarmerImpacted/`)

    - `FarmerImpactedTable.php` - ✅ Harmonisé
    - `FarmerImpactedExcel.php` - ✅ Harmonisé
    - `FarmerImpactedExcelJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

5. **Adg** (`app/Http/Livewire/Adg/`)

    - `AdgTable.php` - ✅ Harmonisé
    - `AdgExcel.php` - ✅ Harmonisé
    - `ExportAdgDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

6. **User** (`app/Http/Livewire/User/`)

    - `UserTable.php` - ✅ Harmonisé
    - `UserExcel.php` - ✅ Harmonisé
    - `ExportUserDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

7. **Purchase** (`app/Http/Livewire/Purchase/`) - Déjà harmonisé via référence

    - `PurchaseTable.php` - ✅ Déjà harmonisé
    - `PurchaseExcel.php` - ✅ Déjà harmonisé
    - `PurchaseExportDataJob.php` - ✅ Déjà harmonisé
    - Vue Blade - ✅ Déjà harmonisée

8. **Farmer** (`app/Http/Livewire/Farmer/`) - Déjà harmonisé via référence

    - `PurchaseTable.php` - ✅ Déjà harmonisé
    - `PurchaseExcel.php` - ✅ Déjà harmonisé
    - `PurchaseFarmerDataJob.php` - ✅ Déjà harmonisé
    - Vue Blade - ✅ Déjà harmonisée

9. **Year** (`app/Http/Livewire/Year/`) - Déjà harmonisé via référence

    - `PurchaseTable.php` - ✅ Déjà harmonisé
    - `PurchaseExcel.php` - ✅ Déjà harmonisé
    - `PurchaseExportYearDataJob.php` - ✅ Déjà harmonisé
    - Vue Blade - ✅ Déjà harmonisée

10. **AgribusinessSign** (`app/Http/Livewire/AgribusinessSign/`)

    - `AgribusinessSignTable.php` - ✅ Harmonisé
    - `AgribusinessSignExcel.php` - ✅ Harmonisé
    - `ExportAgribusinessSignDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

11. **Alert** (`app/Http/Livewire/Alert/`)

    - `AlertTable.php` - ✅ Harmonisé
    - `AlertExcel.php` - ✅ Harmonisé
    - `ExportAlertDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

12. **Buyer** (`app/Http/Livewire/Buyer/`)

    - `BuyerTable.php` - ✅ Harmonisé
    - `BuyerExcel.php` - ✅ Harmonisé
    - `ExportBuyerDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

13. **Chargement** (`app/Http/Livewire/Chargement/`)

    - `ChargementTable.php` - ✅ Harmonisé
    - `ChargementExcel.php` - ✅ Harmonisé
    - `ExportChargementDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

14. **Certification** (`app/Http/Livewire/Certification/`)

    - `CertificationTable.php` - ✅ Harmonisé
    - `CertificationExcel.php` - ✅ Harmonisé
    - `ExportCertificationDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

15. **ChargementItem** (`app/Http/Livewire/ChargementItem/`)

    - `ChargementItemTable.php` - ✅ Harmonisé
    - `ChargementItemExcel.php` - ✅ Harmonisé
    - `ExportChargementItemDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

16. **Delegation** (`app/Http/Livewire/Delegation/`)

    - `DelegationTable.php` - ✅ Harmonisé
    - `DelegationExcel.php` - ✅ Harmonisé
    - `ExportDelegationDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

17. **Delegue** (`app/Http/Livewire/Delegue/`)

    - `DelegueTable.php` - ✅ Harmonisé
    - `DelegueExcel.php` - ✅ Harmonisé
    - `DelegueExcelJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

18. **DelegueSave** (`app/Http/Livewire/DelegueSave/`)

    - `DelegueSaveTable.php` - ✅ Harmonisé
    - `DelegueSaveExcel.php` - ✅ Harmonisé
    - `ExportDelegueSaveJobData.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

19. **DepotVente** (`app/Http/Livewire/DepotVente/`)

    - `DepotventeTable.php` - ✅ Harmonisé
    - `DepotVenteExcel.php` - ✅ Harmonisé
    - `DepotVenteDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

20. **Magasinier** (`app/Http/Livewire/Magasinier/`)

    - `MagasinierTable.php` - ✅ Harmonisé
    - `MagasinierExcel.php` - ✅ Harmonisé
    - `ExportMagasinierJobData.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

21. **Rechargement** (`app/Http/Livewire/Rechargement/`)

    - `RechargementTable.php` - ✅ Harmonisé
    - `RechargementExportExcel.php` - ✅ Harmonisé
    - `ExportRechargementDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

22. **Reclamation** (`app/Http/Livewire/Reclamation/`)

    - `ReclamationTable.php` - ✅ Harmonisé
    - `ReclamationExcel.php` - ✅ Harmonisé
    - `ReclamationDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

23. **Pisteur** (`app/Http/Livewire/Pisteur/`)

    - `PisteurTable.php` - ✅ Harmonisé
    - `PisteurExcel.php` - ✅ Harmonisé
    - `PisteurDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

24. **OperationDelegate** (`app/Http/Livewire/OperationDelegate/`)

    - `OperationDelegateTable.php` - ✅ Harmonisé
    - `OperationDelegateExcel.php` - ✅ Harmonisé
    - `ExportOperationDelegateDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

25. **Storage** (`app/Http/Livewire/Storage/`)

    - `StorageTable.php` - ✅ Harmonisé
    - `StorageExcel.php` - ✅ Harmonisé
    - `ExportStorageDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

26. **PurchaseContentiouse** (`app/Http/Livewire/PurchaseContentiouse/`)

    - `PurchaseContentiouseTable.php` - ✅ Harmonisé
    - `PurchaseContentiouseExcel.php` - ✅ Harmonisé
    - `ExportPurchaseContentiouseDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

27. **RechargeRequest** (`app/Http/Livewire/RechargeRequest/`)

    - `RechargeRequestTable.php` - ✅ Harmonisé
    - `RechargeRequestExcel.php` - ✅ Harmonisé
    - `ExportRechargeRequestDataJob.php` - ✅ Harmonisé
    - Vue Blade - ✅ Harmonisée

### 🔄 En cours d'harmonisation

Aucun composant en cours d'harmonisation.

11. **FarmerKo** (`app/Http/Livewire/FarmerKo/`)

    -   Fichiers à vérifier : `FarmerKoTable.php`, `FarmerKoExcel.php`, etc.
    -   Type d'export : Agriculteurs KO (non validés)

12. **Log** (`app/Http/Livewire/Log/`)

    -   Fichiers à vérifier : `LogTable.php`, `LogExcel.php`, etc.
    -   Type d'export : Journaux système

13. **Lot** (`app/Http/Livewire/Lot/`)

    -   Fichiers à vérifier : `LotTable.php`, `LotExcel.php`, etc.
    -   Type d'export : Lots

14. **OperationDelegate** (`app/Http/Livewire/OperationDelegate/`)

    -   Fichiers à vérifier : `OperationDelegateTable.php`, `OperationDelegateExcel.php`, etc.
    -   Type d'export : Opérations déléguées

15. **Order** (`app/Http/Livewire/Order/`)

    -   Fichiers à vérifier : `OrderTable.php`, `OrderExcel.php`, etc.
    -   Type'export : Commandes

16. **Permission** (`app/Http/Livewire/Permission/`)

    -   Fichiers à vérifier : `PermissionTable.php`, `PermissionExcel.php`, etc.
    -   Type d'export : Permissions

17. **Plot** (`app/Http/Livewire/Plot/`)

    -   Fichiers à vérifier : `PlotTable.php`, `PlotExcel.php`, etc.
    -   Type d'export : Parcelles

18. **Role** (`app/Http/Livewire/Role/`)

    -   Fichiers à vérifier : `RoleTable.php`, `RoleExcel.php`, etc.
    -   Type d'export : Rôles

19. **Sealed** (`app/Http/Livewire/Sealed/`)

    -   Fichiers à vérifier : `SealedTable.php`, `SealedExcel.php`, etc.
    -   Type d'export : Scellés

20. **Sealeds** (`app/Http/Livewire/Sealeds/`)

    -   Fichiers à vérifier : `SealedsTable.php`, `SealedsExcel.php`, etc.
    -   Type d'export : Scellés (pluriel)

21. **Simbox** (`app/Http/Livewire/Simbox/`)

    -   Fichiers à vérifier : `SimboxTable.php`, `SimboxExcel.php`, etc.
    -   Type d'export : Cartes SIM

22. **Sms** (`app/Http/Livewire/Sms/`)

    -   Fichiers à vérifier : `SmsTable.php`, `SmsExcel.php`, etc.
    -   Type d'export : SMS

23. **Speculation** (`app/Http/Livewire/Speculation/`)

    -   Fichiers à vérifier : `SpeculationTable.php`, `SpeculationExcel.php`, etc.
    -   Type d'export : Spéculations

24. **Tpe** (`app/Http/Livewire/Tpe/`)

    -   Fichiers à vérifier : `TpeTable.php`, `TpeExcel.php`, etc.
    -   Type d'export : Terminaux de paiement électronique

## Plan d'harmonisation détaillé

### Étape 1 : Identification et inventaire

1. Pour chaque dossier :
    - Identifier les fichiers `Table.php`, `Excel.php`, et les jobs associés
    - Vérifier s'il y a des vues Blade correspondantes

### Étape 2 : Analyse préalable

1. Pour chaque composant :
    - Identifier le modèle de données concerné
    - Comprendre la logique de filtrage existante
    - Identifier les champs à exporter

### Étape 3 : Mise à jour du composant Table

1. Mettre à jour la méthode `exportSelected()` pour transmettre un tableau de requête au lieu d'un simple ID
2. Conserver les filtres existants (search, date, etc.)

### Étape 4 : Mise à jour du composant Excel

1. Ajouter les propriétés `$startDate`, `$endDate`, `$emailError`, `$dateError`
2. Mettre à jour la méthode `mount()` pour pré-remplir l'email
3. Mettre à jour la méthode `exportSelected()` pour gérer la validation des dates
4. Mettre à jour les règles de validation si nécessaire

### Étape 5 : Mise à jour du job

1. Mettre à jour le constructeur pour accepter les paramètres de date
2. Ajouter la logique de filtrage par date dans la requête
3. Remplacer `chunk()` par `lazy()` pour une meilleure gestion de la mémoire
4. Conserver la logique d'exportation existante

### Étape 6 : Mise à jour de la vue Blade

1. Ajouter les champs de saisie pour les dates de début et de fin
2. Mettre à jour la gestion des erreurs pour inclure les erreurs de date
3. Conserver la structure existante de la vue

### Étape 7 : Tests

1. Tester l'export Excel avec différentes combinaisons de filtres
2. Vérifier que les dates sont correctement appliquées
3. Vérifier que la validation fonctionne correctement
4. Vérifier que la performance est améliorée avec `lazy()`

## Remarques

-   Les composants `Purchase`, `Farmer` et `Year` partagent des composants communs via les dossiers `PurchaseExcel`, `PurchaseFarmer` et `PurchaseYear` dans `app/Http/Livewire/`, d'où leur inclusion dans les composants déjà harmonisés.
-   Pour ces composants partagés, le point 5 du plan d'harmonisation (mise à jour du job pour accepter les paramètres de date, ajouter la logique de filtrage par date, et remplacer `chunk()` par `lazy()`) a été implémenté.
-   Il est important de conserver la cohérence dans le schéma d'export entre tous les composants.
-   Les composants d'export devraient toujours inclure une gestion d'erreur et une validation des entrées.
-   La pagination lazy est cruciale pour les exports volumineux.