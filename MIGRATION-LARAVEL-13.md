# Migration SETBC vers Laravel 13 et Livewire 3 — historique

Journal de la migration menée dans `setbc-web-13`. Chaque étape y est ajoutée au fil de l'eau, la plus récente en bas du journal.

## Cadre

| | |
|---|---|
| Dossier local | `C:\Users\c.nguetta\AppData\Local\envkit\projects\setbc-web-13` |
| Site local | https://setbc-web-13.test (EnvKit, PHP 8.2.36 pour l'instant) |
| Dépôt de travail (`origin`) | https://github.com/CarlosRomaric/setbc-web-13 — branches `main` et `feature/migration-laravel-13` |
| Projet d'origine (`upstream`) | `salioudiabate/setbc-web` — lecture seule : on n'y pousse rien |
| Point de départ | `test/phase-1-caracterisation` @ `1d2d2de8` |
| Cible | Laravel 13 (PHP ≥ 8.3), Livewire 3 |

Pour rester compatible avec le projet existant, on récupère ses correctifs avec `git fetch upstream`, puis on les fusionne au besoin.

## État de départ (inventaire du 2026-12-16)

| Élément | Situation |
|---|---|
| Laravel / PHP | 8.65, PHP 8.2 en local |
| Livewire | 2.12 — 252 classes, 203 vues |
| Tables rappasoft v1 | 55 (32 avec filtres, 48 avec actions groupées / export, 8 avec `asHtml`) |
| `wire:model.lazy` / `.defer` / `.debounce` | 418 / 12 / 17 |
| `emit` / `emitTo` / `emitUp` | 124 en PHP, 140 occurrences JS (`Livewire.emit`, `livewire:load`, `entangle`) |
| wire-elements/modal | 117 fichiers |
| livewire-alert | 264 appels |
| Nova | 3.32 — 44 ressources, 7 composants maison |

Constat : `Log/AuthentificationLogTable` utilise `Rappasoft\LaravelAuthenticationLog`, mais ce package n'est pas installé.

## Décisions

| Date | Décision | Raison |
|---|---|---|
| 2026-12-16 | Migrer dans une copie séparée (`setbc-web-13`), sur un dépôt personnel | Avancer pas à pas sans toucher au projet en production |
| 2026-12-16 | Remplacer rappasoft v1 par une **table maison** (`App\Tables\BaseTable`) plutôt que par un autre plugin | Plus de dépendance qui bloque les montées de version, requêtes maîtrisées, sécurité testée en un seul endroit, design identique |
| 2026-12-16 | Ordre : PHP 8.3 + Laravel 9 → Livewire 3 et tables maison → Nova 3→5 → Laravel 10→13 | Nova 3 tourne encore en Laravel 9 ; une version majeure à la fois, tests au vert entre chaque |

## Plan de migration

- [x] **Phase 1** — Laravel 9, toujours en PHP 8.2 : EnvKit n'a pas de PHP 8.3, et Laravel 9 accepte 8.2. Passage à PHP 8.4 prévu en phase 4.
- [ ] **Phase 2** — Livewire 3 : `emit` → `dispatch`, `wire:model` (`.lazy` → `.blur`, `.defer` → rien, `.debounce` → `.live.debounce`), JS (`Livewire.dispatch`, `livewire:init`), retirer l'import Alpine, wire-elements/modal v2, livewire-alert pour Livewire 3
- [ ] **Phase 2 bis** — les 55 tables rappasoft passées sur la table maison, puis suppression de `rappasoft/laravel-livewire-tables`
- [ ] **Phase 3** — Nova 3 → 4 → 5 (licence payante), réécriture des 7 composants maison en Vue 3
- [ ] **Phase 4** — Laravel 10 → 11 → 12 → 13, PHP 8.3 ou plus
- [ ] Paquets : supprimer `fruitcake/laravel-cors` ; `facade/ignition` → `spatie/laravel-ignition` ; `arkaitzgarro/elastic-apm-laravel` → `elastic/apm-agent-php` ; `jenssegers/agent` → `mobiledetect` ou `hisorange/browser-detect` ; dompdf 3 ; Passport, Sanctum et Telescope en dernière version majeure ; `doctrine/dbal` à retirer si possible
- [ ] Code : `$dates` → `$casts` (3 modèles), vérifier la route `/mcp` et Passport
- [ ] Optionnel : Mix → Vite, Tailwind 2 → 3

## Table maison (remplaçante de rappasoft)

- Classes : `app/Tables/BaseTable.php`, `Column.php`, `Filter.php`, `LockedPropertyException.php`.
- Vues : `resources/views/tables/` et `resources/views/components/datatable/`, copiées classe pour classe du thème Tailwind de rappasoft v1.
- Libellés : `resources/lang/datatable/*.json`, chargés dans `AppServiceProvider`.
- Toute valeur publique est revalidée au moment de construire la requête :
  - recherche bornée, jokers LIKE neutralisés ;
  - tri limité aux colonnes déclarées, sens `asc` ou `desc` uniquement ;
  - filtres typés ;
  - nombre de lignes par page limité à 10, 25 ou 50 ;
  - sélection recoupée avec `query()` ;
  - propriétés verrouillées (`$locked`, puis `#[Locked]` en Livewire 3).
- Une nouvelle table fournit `query()`, `columns()` et, au besoin, `filters()`, `applySearch()`, `defaultSort()` et `bulkActions()`.

### Tables migrées

| Table | Commit | Tests |
|---|---|---|
| `Certification/CertificationTable` | `862a32e6` | `tests/Feature/Tables/CertificationTableTest.php` — 13 verts |
| Lot 1, 10 tables (journal du 2026-12-16) | `ef20cd64` | `tests/Feature/Tables/TablesLot1Test.php` — 4 verts |
| Lot 2, 9 tables (journal du 2026-12-17) | `1513aa1a` | `tests/Feature/Tables/TablesLot2Test.php` — 5 verts |
| Lot 3, 10 tables (journal du 2026-12-17) | `ad08dede` | `tests/Feature/Tables/TablesLot3Test.php` — 8 verts |
| Lot 4, 8 tables (journal du 2026-12-17) | ce commit | `tests/Feature/Tables/TablesLot4Test.php` — 6 verts |

## Mise en route locale

- Composer passe par `composer.local.json` / `composer.local.lock` (non versionnés), avec PHP 8.2 :
  `COMPOSER=composer.local.json php82 composer.phar install --ignore-platform-req=ext-pcntl --ignore-platform-req=ext-posix`
- Le `php` par défaut est en 8.4, ce qui fait planter Laravel 8 : utiliser `php82`.
- Sur une copie neuve : créer `storage/framework/{cache/data,sessions,views,testing}` et copier `storage/oauth-*.key`.
- Tests : base MySQL partagée `setbc_testing` (`DatabaseTransactions`, sans migration automatique).
- `.env` : `APP_URL=https://setbc-web-13.test`, `DB_DATABASE=setbc_web_13` (copie de `setbc_web` faite le 2026-12-16), `MAIL_FROM_ADDRESS=no-reply@setbc-web-13.test`. Symfony Mailer refuse un mail sans expéditeur, alors que SwiftMailer le laissait passer.
- Tests : lancer PHPUnit **dossier par dossier**. Deux contrôleurs de régularisation appellent `set_time_limit(300)`, ce qui fait tomber la suite complète au bout de 300 s quand elle tourne en un seul processus.

## Journal

### 2026-12-16

- Inventaire des dépendances et des usages Livewire / rappasoft / Nova ; liste des travaux de migration.
- Copie du projet dans `setbc-web-13`, branche `feature/migration-laravel-13` créée depuis `test/phase-1-caracterisation`.
- Choix de la table maison plutôt qu'un plugin de remplacement.
- POC sur `CertificationTable` (commit `862a32e6`), 13 tests de sécurité verts. Il corrige au passage :
  - `destroySelected()`, appelable sans le droit « CERTIFICATION SUPPRESSION » ;
  - la recherche, qui annulait les filtres de date ;
  - le tri de l'en-tête, qui ne s'appliquait pas.
- Dépôt https://github.com/CarlosRomaric/setbc-web-13 créé, historique complet poussé ; remotes `origin` (dépôt perso) et `upstream` (dépôt d'origine).
- Site EnvKit `setbc-web-13.test` déclaré en PHP 8.2.36, `APP_URL` passé à `https://setbc-web-13.test`.
- Recette à l'écran de `/certifications`, avec 2 certifications de test créées par le formulaire de l'application puis supprimées :
  - en-têtes, tri par défaut (nom décroissant) et rafraîchissement après création (`refreshList`) : OK ;
  - tri par l'en-tête, avec la pastille « Tri appliqué : Nom : A-Z » : OK ;
  - recherche sur la spéculation (« caf » → Café) : OK ;
  - `' OR 1=1 --` et `%` ne ramènent aucune ligne : OK ;
  - filtre « Date de début », avec sa pastille et le compteur sur le bouton Filtres : OK.
- Erreurs de console sans rapport avec la table : jQuery absent pour select2, c3 absent sur le tableau de bord, scripts externes non chargés. Elles ne touchent pas au code modifié ; reste à vérifier qu'elles existent aussi dans setbc-web.
- Comparaison côte à côte avec la table rappasoft de setbc-web : pas encore faite. Le gabarit est repris classe pour classe.
- Base locale dédiée `setbc_web_13`, copiée de `setbc_web` (96 tables, 12 292 utilisateurs, 149 441 achats, copie en 210 s). Le `.env` pointe dessus ; le tableau de bord s'affiche.
- **Rappel : la production tourne sur SQL Server**, le local sur MySQL/MariaDB. Chaque phase devra vérifier le pilote `sqlsrv` (extension `pdo_sqlsrv` de la version de PHP visée, version minimale de SQL Server exigée par Laravel). Les tests locaux, sur MySQL, ne le prouvent pas.

#### Phase 1 : Laravel 9.52 (PHP 8.2)

- `composer.json` : laravel/framework `^9.52`, dompdf `^3.1` (les versions 1 et 2 sont bloquées par des alertes de sécurité), sanctum 2.15, passport 10.4, telescope 4.14, livewire 2.12, excel 3.1.48, `spatie/laravel-ignition` à la place de `facade/ignition`, collision 6. `fruitcake/laravel-cors` est retiré au profit du `HandleCors` natif.
- SwiftMailer → Symfony Mailer : `ExportExcelProducteurPreregistre` (`attach()` + `html()`).
- Suite PHPUnit (3060 tests, lancée dossier par dossier) : 32 dossiers verts. Les échecs ont été comparés avec setbc-web sous Laravel 8.
  - **Régressions Laravel 9, corrigées :**
    - `GuardMcpOAuth` : `InputBag::get()` lève une exception (erreur 500) sur `client_id[]=` / `scope[]=` ; lecture brute, le refus 400 est conservé.
    - « Mot de passe oublié » Nova : Laravel 9 sérialise la closure `afterResponse`, et le broker emportait une connexion PDO ; il est maintenant résolu dans la closure.
    - Tests adaptés à Symfony Mailer (`ValidatesExportEmailTraitTest`, `ChargementItemExportTest`, `ExportFileLivraisonTest`). Le code applicatif interceptait déjà `\Throwable`.
    - `TrimStrings` retire désormais les espaces Unicode en bord de saisie. Le test de régularisation vérifie l'espace insécable au milieu d'un matricule.
  - **Échecs qui existent déjà sous Laravel 8**, non traités ici : `PendingPaymentLimitsNovaEndToEndTest` (4), `FarmerImpactedScopeTest` (2), `PreventSameRequestSyncTest` (2), `SealedFormatManagerTest` (3, rôle absent de `setbc_testing`).
- `composer audit` : 43 alertes, attendues sur cette étape intermédiaire (Laravel 9 n'a plus de correctifs).

#### Phase 2 réordonnée : les tables d'abord (Laravel 9, Livewire 2)

- **Contrainte de versions** : Livewire 3 exige Laravel 10, et Nova 3 s'arrête à Laravel 9 (`illuminate/support ^8.67|^9.0`). L'ordre devient :
  1. remplacement des 54 tables rappasoft par `App\Tables\BaseTable`, sous Livewire 2 ;
  2. passage de Nova 3 à Nova 4 ;
  3. Laravel 10 ;
  4. Livewire 3 ;
  5. Laravel 11, 12 et 13, puis Nova 5.
- La table maison prend ce dont les tables reprises ont besoin :
  - `Column::make($libelle)` sans clé, `searchable()` (OR groupés), `addClass()`, `format($valeur, $colonne, $ligne)` comme rappasoft ;
  - `Filter::handledInQuery()` et `filterValue()` ;
  - `perPageOptions()`, `$paginate`, `selectedKeys()`.
- **Lot 1, 10 tables** : `AgribusinessActiveTable`, `SimboxTable`, `Sealeds\AssignedSealedsTable`, `Sealeds\CooperativesTable`, `PermissionTable`, `RoleTable`, `Speculation\Table`, `Year\OperationDelegateTable`, `Farmer\PlotTable`, `Plot\PlotTable`.
  - Défauts trouvés et corrigés. **Ils existent aussi dans setbc-web, donc en production** :
    - Les deux tables de parcelles chargeaient une relation `culture` qui n'existe pas : elles plantaient à l'affichage.
    - Une fois l'affichage réparé, la recherche des parcelles, faite de `orWhere` hors groupe, sortait du périmètre de la coopérative.
    - `Speculation\Table` appelait la vue `backend.speculations.actions`, qui n'existe pas (la bonne est `backend.speculation.actions`). La liste plantait pour qui avait le droit d'édition.
    - Suppressions groupées sans contrôle de droit, appelables par un message Livewire : spéculations, parcelles (×2).
    - `SimboxTable::exportSelected()` téléchargeait toutes les simbox, sans contrôle : retirée, aucun bouton ne l'utilisait.
    - Les tables Sealeds étaient écrites pour l'API de rappasoft v2, que la v1 installée ignore. La colonne « Plages de scellés » lisait la colonne au lieu de la ligne : elle affichait toujours « Aucune plage ».
    - Les cellules de scellés passaient par `backend.actions.html`, qui affiche du HTML brut. Elles passent maintenant par des vues qui échappent leur contenu (`tables.cells.code`, `tables.cells.badge`).
    - La recherche de `Speculation\Table` et de son tri visaient une colonne `name` qui n'existe pas.
  - Tests : `tests/Feature/Tables/TablesLot1Test.php`, 4 tests. Le dossier `tests/Feature/Tables` passe en entier (17 tests). Sealed, Permissions, Security et Agribusiness gardent les mêmes résultats.
  - Recette à l'écran : à faire. La session du navigateur a expiré après la copie de la base.

### 2026-12-17

- **Lot 2, 10 tables** (35 restent sur rappasoft) : `Storage\verifiedPurchaseItemTable`, `Year\DepotVenteTable`, `OperationDelegate\OperationDelegateTable`, `Backup\BackupTable`, `PurchaseContentiouse\PurchaseContentiouseTable`, `Guide\GuideQuestionTable`, `AgribusinessSign\Table`, `Alert\AlertTable`, `Alert\AlertActivation`.
  - Défauts trouvés et corrigés. **Ils existent aussi dans setbc-web, donc en production** :
    - Recherches faites de `orWhere` hors groupe, qui sortaient du périmètre : opérations des délégués (montant ou libellé : opérations de toutes les coopératives), dépôts-ventes d'une campagne (référence d'achat : dépôts des autres coopératives), comptes à activer (comptes des autres coopératives), demandes de coopérative (montraient aussi les demandes validées).
    - `AlertActivation` : `if (auth()->user()->type = "CONSEIL")` était une **affectation**. Le compte connecté devenait CONSEIL en mémoire pour le reste de la requête.
    - `AlertActivation::exportSelected()` envoyait au navigateur la liste complète des comptes, alors que le job n'en lit que les id. Elle n'envoie plus que les id.
    - `destroySelected()` sans bouton ni contrôle de droit, parfois sur la **mauvaise table** : supprimées.
      - `verifiedPurchaseItemTable` supprimait dans `storages` les ids de scellés.
      - `PurchaseContentiouseTable` supprimait dans `purchases` les ids de contentieux.
      - `AlertActivation` supprimait dans `alerts` les ids de comptes.
      - `AlertTable` et `AgribusinessSign\Table` n'avaient aucun contrôle de droit.
    - `PurchaseContentiouseTable` : la colonne « Quantité » n'avait pas de `return`, donc elle restait toujours vide. Les colonnes « Quantité » et « Actions » plantaient si le scellé n'avait pas de ligne d'achat.
    - `GuideQuestionTable` : `pendingDeleteId` est verrouillée, le navigateur ne peut plus la réécrire entre la question et la confirmation.
    - Fenêtres d'export : elles reçoivent maintenant des valeurs validées (terme de recherche nettoyé, dates `Y-m-d`, ids recoupés avec le périmètre) et non plus les valeurs brutes du navigateur.
    - Cellules en HTML brut (`backend.actions.html`) remplacées par des vues qui échappent leur contenu : `tables.cells.center`, `stacked`, `mono`.
  - Mise de côté : `Log\AuthentificationLogTable`. Elle dépend de `rappasoft/laravel-authentication-log`, qui n'est pas installé : la page `tools/logs/authentification` ne peut pas fonctionner aujourd'hui. Il faut décider entre installer le paquet et retirer la page.
  - Tests : `tests/Feature/Tables/TablesLot2Test.php`, 5 tests. Le dossier Tables passe en entier (22 tests) ; Guide, Agribusiness, Security et DepotVente aussi.
  - Recette à l'écran : à faire, comme pour le lot 1.
- **Suivi hors tables** : les fenêtres d'export (`*Excel`) gardent leurs paramètres dans des propriétés publiques. Le navigateur peut donc les réécrire avant de lancer le job (par exemple, les ids de comptes d'`alert-activation-excel`). À traiter avec les composants Livewire.
- **Lot 3, 10 tables** (25 restent sur rappasoft) : `Fee\FeeTable`, `RechargeRequest\RechargeRequestTable`, `Rechargement\RechargementPosTable`, `Year\RechargementTable`, `Year\RechargementPosTable`, `ChargementItem\ChargementItemTable`, `Adg\AdgTable`, `Year\ChargementTable`, `FarmerImpacted\FarmerImpactedTable`, `FarmerPreRegister\FarmerPreRegisterTable`.
  - Socle : `BaseTable::likeExact()` donne le terme échappé pour LIKE, sans joker. Sur SQL Server (production) l'échappement se fait entre crochets (`[%]`, `[_]`), sur MySQL par `\`. Le trait `App\Tables\Concerns\FiltresRechargement` regroupe le statut, la recherche et le « vu » des trois tables de rechargements.
  - Défauts trouvés et corrigés. **Ils existent aussi dans setbc-web, donc en production** (non corrigés là-bas, à la demande de Carlos) :
    - Recherches avec des `orWhere` hors groupe, qui sortaient du périmètre :
      - demandes de rechargement : celles des autres coopératives, et les demandes déjà traitées ;
      - rechargements POS d'une campagne : ceux des autres coopératives et des autres campagnes ;
      - chargements d'une campagne : ceux des autres coopératives et des autres campagnes ;
      - pré-inscrits : un nom de délégué faisait sortir des producteurs d'autres coopératives et des producteurs déjà validés.
    - `Year\ChargementTable` :
      - hors coopérative, la recherche visait `delegation_name`, une colonne absente de `chargements`, ce qui donnait une erreur SQL ;
      - la vue des actions lit `$currentUser`, que la table ne lui passait pas : la page plantait dès qu'une ligne s'affichait ;
      - le bouton « Transferer » est calculé mais n'est jamais passé à la vue. C'est laissé tel quel, à trancher.
    - `AdgTable` : pour un profil non prévu (DEVELOPER, ADMINISTRATEUR…), `query()` ne renvoyait rien et la page plantait. La liste est vide à présent.
    - `destroySelected()` sans bouton ni contrôle de droit, retirée de cinq tables :
      - `AdgTable` supprimait des **comptes** ;
      - `ChargementItemTable` supprimait dans `lots` les ids de sacs chargés ;
      - `RechargeRequestTable` et les deux `RechargementPosTable` supprimaient sans contrôle.
    - Propriétés verrouillées pour que le navigateur ne puisse plus les réécrire :
      - `FeeTable::pendingDeleteId` ;
      - `ChargementItemTable::chargementId` et `referenceChargement` (le chargement exporté) ;
      - `year` des tables de campagne.
    - Fenêtres d'export : elles reçoivent des valeurs validées (recherche nettoyée, dates `Y-m-d`).
    - `FarmerImpactedTable` : les dates restent appliquées à la sous-requête des achats (`handledInQuery`). `query()` reste publique pour `FarmerImpactedScopeTest`.
  - Tests :
    - `tests/Feature/Tables/TablesLot3Test.php` : 8 tests. Le dossier Tables passe en entier (30 tests, 152 assertions).
    - Fee (13), Farmer (115), Chargement (214), Exports (282, 1 ignoré), Security (220), Rechargement (47), Permissions (10) et Layout (4) passent aussi.
    - Campaign : seuls restent les 4 échecs `PendingPaymentLimitsNova`, déjà là avant le lot.
  - Recette à l'écran : à faire, comme pour les lots 1 et 2.
- **Lot 4, 8 tables** (17 restent sur rappasoft) : `Sealed\SealedTable`, `FarmerKo\Table`, `Buyer\BuyerTable`, `Farmer\PurchaseTable`, `Storage\StorageTable`, `Year\PaiementFailedTable`, `DepotVente\DepotventeTable`, `Magasinier\MagasinierTable`.
  - Socle :
    - `BaseTable::likeExact()` lit le pilote sur la connexion par défaut. Il ne passe plus par `query()`, ce qui faisait une récursion quand `query()` appelle `like()`.
    - Nouvelle cellule `tables.cells.strong` : gras, échappé, rouge en option.
  - Défauts trouvés et corrigés. **Ils existent aussi dans setbc-web (develop2 et test/phase-1-caracterisation), donc en production** :
    - ⚠️ **`FarmerKo\Table::getDataForExcel()` exécute une commande shell.** La colonne « Département/Délégation » est écrite entre accents graves (`` `…` ``) : en PHP, c'est `shell_exec()`. La fiche de la coopérative, interpolée dans la chaîne, part au shell du serveur. `exportSelected()` est publique, donc joignable depuis le navigateur. Remplacé par l'expression voulue.
    - `SealedTable` (scellés d'un lot) :
      - le filtre passait par `whereHas('lot', lot_id = …)`, mais `lots` n'a pas de colonne `lot_id` : la page tombait en erreur SQL ;
      - la recherche exigeait `num` ET `code` sur le lot ;
      - les colonnes **affectaient** `statut = "USED"` au lieu de comparer ;
      - l'export lisait `purchaseItem` (une liste) comme un objet ;
      - le lot est maintenant figé à l'ouverture.
    - `date_format_fr()` : la première définition de `app/Utilities/helpers.php` attend le format `Ymd H:i:s` et lève une exception sur toute date Eloquent. Plus utilisée par les tables du lot. Le helper reste à corriger, et `FarmerKoExcel` utilise encore `custom_date()`, fragile de la même façon.
    - HTML brut (`backend.actions.html`) sur les champs saisis :
      - `BuyerTable` : référence, sigle et délégation ;
      - `MagasinierTable` : matricule ;
      - `DepotventeTable` : montant et statut, non saisis mais retirés aussi.
    - Recherches avec des `orWhere` hors groupe :
      - magasins, pour une délégation : ceux des autres délégations ;
      - paiements en attente : ceux des autres coopératives, et des paiements déjà réglés.
    - Pages qui plantaient pour certains profils :
      - `MagasinierTable` : pour DEVELOPER (pourtant prévu par les colonnes), `query()` ne renvoyait rien. DEVELOPER voit désormais comme CONSEIL ; un profil non prévu voit une liste vide.
      - `StorageTable` : un profil non prévu voit une liste vide.
    - `Farmer\PurchaseTable` : les critères avancés arrivaient du navigateur sans contrôle. Un tableau à la place d'un texte faisait planter la page. Ils sont filtrés (clés connues, textes, dates `Y-m-d`) et verrouillés.
    - `destroySelected()` sans contrôle de droit, retirée de 8 tables. Elle supprimait en particulier des **achats** (Farmer\PurchaseTable), des **comptes** (Magasinier) et des **coopératives** (Buyer).
  - Inchangé, à trancher : la campagne (`$year`) de `Year\PaiementFailedTable` n'a jamais filtré la liste.
  - Tests :
    - `tests/Feature/Tables/TablesLot4Test.php` : 6 tests.
    - `DepotventeSearchTest` passe la recherche par `search` (et non plus `filters.search`) ; `DepotventeTable::query()` reste publique et contient la recherche.
    - Tables (36 tests), DepotVente (76), Purchase (230), Agribusiness (104), Farmer (115), Exports (282, 1 ignoré), Security (220) et Chargement (214) passent.
    - Sealed : seules restent les 3 erreurs `SealedFormatManagerTest`, déjà connues.
  - Recette à l'écran : à faire.
