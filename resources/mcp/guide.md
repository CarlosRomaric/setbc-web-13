# Guide métier SETBC

SETBC enregistre les achats bord champ de cacao et de café en Côte d'Ivoire pour le Conseil du
Café-Cacao (CCC). Base SQL Server, schéma `setbc_ci`. Écrire du T-SQL (`TOP n`, pas `LIMIT`).

## Tables principales (colonnes)

- agribusinesses: id nchar(36), name, reference, sigle, address, email, created_year, sms_amount, delegation_id nchar(36), departement, city, phone, manager, pos_id nvarchar(36), status, created_at, updated_at, idSetbcCoop
- users: id nchar(36), reference, lastname, firstname, username, username_panelys, phone, other_phone, email, email_verified_at, password, type, remember_token, agribusiness_id nchar(36), buyer_id nchar(36), departement, delegation_id nchar(36), is_active, first_activation, last_password_change_date, created_at, updated_at, _token, idSetbcDelegue
- farmers: id nchar(36), identifier, matricule_fixed, lastname, firstname, civility, phone, other_phone, older_phone, sub_prefecture, birthday, birth_place, residence, delegation, departement, picture, agribusiness_id nchar(36), buyer_id nchar(36), created_at, updated_at, kyc, numPieceIdentite, comment
- purchases: id nchar(36), reference, farmer_id nchar(36), user_id nchar(36), amount_push, latitude, longitude, origin, type, year_id nchar(36), reference_synchro, status, certifications, created_at, updated_at, cash_amount, setbc_reference, hash, total_weight, date_paiement, mobile_money_phone, gateway, deposit_amount, total_amount_purchase
- purchase_items: id nchar(36), purchase_id nchar(36), code, weight, amount, created_at, updated_at
- sealeds: id nchar(36), code, statut, sealed_badge_id nchar(36), purchase_item_id nchar(36), created_at, updated_at, lot_id nchar(36), auto_created_at
- lots: id nchar(36), num, number, state, created_at, updated_at, user_id nchar(36), delegation_id nchar(36), departement_id nvarchar(255), type
- chargements: id nchar(36), reference, user_id nvarchar(36), speculation_id nvarchar(36), year_id nvarchar(36), quantity, load_quantity, date, status, created_at, updated_at, type_produit, certification_id nchar(36), end_chargement
- chargement_items: id nchar(36), chargement_id nchar(36), storage_id nvarchar(36), user_id nchar(36), sealed_id nchar(36), weight, created_at, updated_at
- storage_chargement: storage_id nchar(36), chargement_id nchar(36), created_at, updated_at
- storages: id nchar(36), agribusiness_id nchar(36), buyer_id nchar(36), name, description, town, created_at, updated_at
- depotventes: id nchar(36), agribusiness_id nchar(36), farmer_id nchar(36), purchase_id nchar(36), due_date, created_at, updated_at, status
- verified_purchases: id nchar(36), reference, storage_id nchar(36), purchase_id nchar(36), user_id nchar(36), latitude, longitude, created_at, updated_at
- verified_purchase_items: id nchar(36), verified_purchase_id nchar(36), code, status, purchase_item_id nchar(36), created_at, updated_at
- years: id nchar(36), type, name, price, tare, push_percent, year, month_start_at, year_start_at, month_end_at, year_end_at, yield, min_weight, max_weight, state, speculation_id nvarchar(36), code_ccc, created_at, updated_at, tolerance_min_chargement, tolerance_max_chargement, ccc_id
- speculations: id nchar(36), speculation_name, code_ccc, created_at, updated_at
- certifications: id nchar(36), name, code, speculation_id nchar(36), created_at, updated_at
- delegations: id nchar(36), identifier, delegation_name, manager_firstname, manager_lastname, manager_phone_2, manager_email, manager_name, matricule, city, manager_phone, created_at, updated_at, latitude, longitude
- departements: id numeric(20,0), name, delegation_id nvarchar(36), code_ccc, region_id, created_at, updated_at
- farmer_mobile_money_numbers: id uniqueidentifier, farmer_id nvarchar(255), phone, receiver_prefix, pos_id nvarchar(50), status, created_by, created_at, updated_at
- farmer_payouts: id bigint, partner_reference, farmer_id nchar(36), matricule, delegue_id nchar(36), sender_number, pos_id, deposit_amount, payout_amount, receiver_prefix, receiver_reference, gateway, transaction_reason, deposit_reference, payout_reference, state, panelys_code, panelys_message, raw_response, payout_retryable, attempts, sent_at, last_checked_at, settled_at, created_at, updated_at
- agribusiness_sealeds: id nchar(36), agribusiness_id nchar(36), sealed_id nchar(36), assigned_by, assigned_at, created_at, updated_at
- quota_farmers: id nchar(36), quota, farmer_id nchar(36), year_id nchar(36), created_at, updated_at
- reclamations: id uniqueidentifier, reference, initiator, email, phone, reclamation_type, description, attachment, message_content, statut, canal, agribusiness_id nvarchar(255), created_at, updated_at, user_id, motif

Pour une autre table ou un doute sur une colonne :
`SELECT COLUMN_NAME, DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = '...'`.

## Liens entre tables

- Coopérative = `agribusinesses`. Son code (SCxxxxxx) est `agribusinesses.reference` (il n'y a pas de colonne `code`).
- Producteur → coopérative : `farmers.agribusiness_id`. Achat → producteur : `purchases.farmer_id`.
- Sac (scellé) ↔ achat : **`sealeds.code = purchase_items.code`**. `sealeds.purchase_item_id` est toujours vide.
  `sealeds.code` et `purchase_items.code` ne sont pas uniques : joindre par `EXISTS` plutôt que par `JOIN` pour compter.
- Chargement → sacs : `chargement_items.chargement_id`, et `chargement_items.sealed_id` → `sealeds.id`.
- Magasin d'un chargement : `storage_chargement` (pivot, une ligne) et aussi `chargement_items.storage_id` (une ligne par sac).
  Coopérative d'un magasin : `storages.agribusiness_id`. Coopérative d'un chargement : celle de son magasin
  (ou `users.agribusiness_id` de `chargements.user_id`).
- Campagne : `years` (`state = 1` = campagne en cours, une ligne par spéculation : cacao et café).
  **La campagne d'un sac se lit sur l'achat (`purchases.year_id`), pas sur le chargement** : le premier camion d'une
  campagne emporte souvent le reliquat de la précédente.
- Producteurs pré-enregistrés : `farmers.kyc = '-2'`, leur `farmers.id` est leur matricule (nchar(36) complété d'espaces).

## Pièges de données

- `chargements.load_quantity` n'est pas fiable : le poids d'un chargement est `SUM(chargement_items.weight)`.
- Les poids (`purchase_items.weight`, `purchases.total_weight`) sont **nets** : tare de 1 kg par sac déjà retirée.
  Un écart entre la pesée de la coopérative et SETBC égal au nombre de sacs est normal.
- Le poids d'un sac est une moyenne (poids de l'achat divisé par le nombre de scellés) : on ne peut pas identifier un sac par son poids.
- `farmers.phone` n'est pas unique (des milliers de doublons) : ne jamais identifier un producteur par son seul téléphone.
- `farmers.kyc` est du texte (valeurs '-2', '-1', '0', '1', '2', NULL et la chaîne '(NULL)') : comparer à une chaîne, jamais à un entier.
- `farmers.delegation` est du texte libre (une vingtaine de valeurs pour 13 DR) : passer par `delegations` ou par le département.
- `purchases.created_at` vient de l'horloge du terminal et peut être faux (achats antidatés) ; `year_id` est fiable.
- La coopérative « Alyssa Bridges » (référence « Exercitation invento ») est un jeu de test : l'exclure des comptages.
- Statuts de chargement réellement utilisés : `En attente`, `Démarré`, `En pause`, `Terminé`. **« Annulé » n'existe pas** :
  annuler un chargement veut dire le supprimer. Un chargement `Terminé` est déjà transmis à SYDORE (connaissement).
- Les références du support perdent souvent un tiret : chercher avec `REPLACE(reference, '-', '') LIKE '%...%'`,
  puis vérifier la référence complète (plusieurs chargements partagent les mêmes chiffres).

## Corrections courantes (ordre des requêtes)

Toujours : lire d'abord, vérifier la référence exacte et la coopérative, puis proposer.

**Supprimer un chargement**
1. `DELETE` des `chargement_items` du chargement ;
2. `DELETE` de sa ligne `storage_chargement` (clé étrangère NO ACTION : sinon la suppression du chargement échoue) ;
3. `DELETE` du chargement.
Les scellés restent `USED` : ils appartiennent toujours à leurs achats.
Hors SQL : nettoyer la clé Redis `chrg:<référence>` sur le serveur de production (prodccc), sinon le TPE affiche encore le chargement.

**Retirer des sacs d'un chargement**
1. `DELETE` des lignes `chargement_items` concernées ;
2. `UPDATE chargements SET load_quantity = (SELECT SUM(weight) ...)` du chargement.
Hors SQL : `ZREM chrg:<référence> <code>` pour chaque scellé sur prodccc.

**Changer le magasin d'un chargement**
1. `UPDATE storage_chargement SET storage_id = <nouveau>` ;
2. `UPDATE chargement_items SET storage_id = <nouveau>` pour ses sacs.
Le nouveau magasin doit avoir le même `agribusiness_id`. Ne pas toucher `created_at` / `updated_at`.

**Supprimer un achat (pour ressaisie)**
Refuser sans avis si l'achat a été payé autrement qu'en espèces (Push, Mobile Money) : l'argent n'est pas repris.
1. Retirer ses sacs des chargements (voir plus haut) ;
2. `DELETE` de `verified_purchase_items` puis `verified_purchases` (FK NO ACTION sur l'achat) ;
3. `DELETE` de `purchase_items` puis `purchases` ;
4. `UPDATE sealeds SET statut = 'NO USED'` pour les codes qui ne sont plus dans aucun `purchase_items`.
Vérifier `depotventes.purchase_id` (pas de clé étrangère).
Hors SQL : purger les clés Redis `chrg:` (ZREM), `achats:<id>` et `hash:<hash>` sur prodccc.

**Réaffecter un achat à un autre producteur**
`UPDATE purchases SET farmer_id = <nouveau> WHERE id = ... AND farmer_id = <ancien>` ; mettre aussi à jour
`depotventes.farmer_id` s'il y en a. `purchases.hash` (CRC32 du contenu) devient faux : le signaler.
Un achat payé est une donnée financière : le dire à l'utilisateur.

**Corriger des poids**
Répartir le poids sur les scellés réellement en base (tronqué au centime, reliquat sur le dernier sac), recopier sur
`chargement_items.weight`, puis recalculer `load_quantity`. Les montants ne changent que si l'utilisateur le demande.
