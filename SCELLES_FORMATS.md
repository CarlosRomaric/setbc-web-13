# Formats de scellés : activation et contrat TPE

Le format `order_year_country_sequence` comporte 11 chiffres : année de commande (25 ou 26), pays (01), numéro d'ordre sur 7 chiffres. Les quatre plages confirmées sont :

| Début | Fin |
| --- | --- |
| 25010000001 | 25011000000 |
| 25011000001 | 25012000000 |
| 26010000001 | 26011000000 |
| 26011000001 | 26012000000 |

Le format historique à 14 chiffres conserve ses règles. Aucun support de 24 chiffres n'est ajouté : le format actuellement demandé comporte 11 chiffres.

## Règles indépendantes des entreprises

Les formats sont gérés dans la page Livewire **Gestion des scellés → Règles des scellés** (`/gestion-scelles/formats`), réservée aux rôles ADMINISTRATEUR et DEVELOPER via le droit `manageSealedFormats`. Le tableau affiche **ID**, **Regex** et **Nombre de coopératives**. Les actions Modifier et Supprimer sont accessibles sur chaque ligne. L'ajout et la modification s'ouvrent dans une modal Livewire avec deux volets : Format du scellé et Coopératives. La liste est recherchable par nom ou regex et paginée. Le tableau liste des règles, sans consulter ni générer les scellés.

La suppression ouvre une modal de confirmation, retire les habilitations et désactive la règle en base (`is_active = false`). Ses données sont conservées pour réserver le format, préserver les historiques et éviter de réactiver une règle initiale issue de la configuration. La migration `2026_10_26_120000_add_is_active_to_sealed_formats_table.php` doit être appliquée avant le déploiement de cette interface.

Le formulaire permet de saisir un nom, une regex ancrée de `^` à `$` sans délimiteurs, la longueur, le préfixe commun, les plages et les coopératives habilitées. La recherche des coopératives renvoie 25 résultats à la fois ; la sélection reste conservée entre les recherches. Une règle sans coopérative sélectionnée n'accorde aucune habilitation. L'enregistrement de la règle et des habilitations est atomique. La longueur d'une règle existante ne peut pas changer ; le format historique à 14 chiffres ne peut pas être redéfini.

La migration `2026_10_22_120000_create_sealed_formats_table.php` crée `sealed_formats`, reprend les définitions de `config/sealed-formats.php` sans changer leurs clés et conserve les habilitations existantes. Une définition enregistrée en base prime sur la configuration initiale. Chaque définition contient `length`, `prefix_length`, `regex` et `ranges`. Les nouvelles clés sont générées à la création et restent indépendantes du nom d'une entreprise. Le registre est lu une fois par requête ou tâche, sans cache persistant entre les opérations. Les tests de regex côté serveur bornent le travail du moteur PCRE et exigent une correspondance sur le code entier.

Une coopérative peut être autorisée pour plusieurs formats, y compris de même longueur. Chaque code doit correspondre à un format autorisé pour cette coopérative. Les nouvelles règles doivent rester distinctes du format historique de 14 chiffres, dont le traitement reste dédié. Les codes et bornes sont numériques, de longueur fixe ; les plages doivent correspondre exactement à la regex. Les importateurs par plage utilisant encore des entiers PHP, un futur format dépassant la capacité entière de PHP nécessitera leur adaptation avant activation.

## Autorisation par coopérative

Exécuter les migrations avant de déployer le code applicatif, puis redémarrer les workers de queue selon la procédure habituelle. La table `sealed_format_authorizations` reste la source des habilitations. La migration de l'interface ne modifie pas les autorisations déjà renseignées.

La colonne `agribusiness_id` référence l'identifiant de `agribusinesses`, et non sa référence métier `SC…`. Insérer une ligne par couple coopérative/format ; une contrainte unique empêche les doublons. Par exemple, dans `php artisan tinker`, avec l'identifiant réel :

```php
App\Models\SealedFormatAuthorization::firstOrCreate([
    'agribusiness_id' => 'IDENTIFIANT_REEL_DE_LA_COOPERATIVE',
    'format' => 'order_year_country_sequence',
]);
```

Supprimer cette ligne pour révoquer l'accès. L'autorisation n'utilise pas de cache persistant ; les tâches différées la relisent à leur exécution. Une opération déjà en cours conserve sa lecture de l'autorisation. Les achats déjà enregistrés restent conservés. Les anciennes attributions restent conservées, mais ne permettent pas de contourner la révocation lors des opérations contrôlées.

## API et fonctionnement hors ligne

`GET /api/v1/scelles-series/infos` conserve les champs `status` et `base`. `base` reste une chaîne pour une version antérieure à 1.27.0, et un tableau pour les versions suivantes.

Uniquement pour une coopérative autorisée, trois champs supplémentaires sont renvoyés :

```json
{
  "regex": "^(?:25|26)01(?!0000000)(?:[01][0-9]{6}|2000000)$",
  "sealed_ranges": [
    {"from": "25010000001", "to": "25011000000"},
    {"from": "25011000001", "to": "25012000000"},
    {"from": "26010000001", "to": "26011000000"},
    {"from": "26011000001", "to": "26012000000"}
  ],
  "sealed_formats": {
    "order_year_country_sequence": {
      "length": 11,
      "prefix_length": 4,
      "regex": "^(?:25|26)01(?!0000000)(?:[01][0-9]{6}|2000000)$",
      "ranges": [
        {"from": "25010000001", "to": "25011000000"},
        {"from": "25011000001", "to": "25012000000"},
        {"from": "26010000001", "to": "26011000000"},
        {"from": "26011000001", "to": "26012000000"}
      ]
    }
  }
}
```

`sealed_formats` contient uniquement les définitions autorisées pour la coopérative. `regex` combine leurs expressions et `sealed_ranges` réunit leurs plages.

`regex` est une expression sans délimiteurs PHP et valide les formats supplémentaires autorisés ; le TPE conserve sa validation historique en parallèle. Il doit effectuer une correspondance sur le code entier, sans mode multiligne, et stocker les codes sous forme de chaînes. Les plages indiquent les bornes officielles ; elles ne représentent pas une attribution exclusive à une coopérative.

Les séries historiques et leurs archives restent séparées des nouveaux codes : aucun ajout de positions des nouveaux formats dans les bitmaps existants. `GET /api/v1/scelles` permet aux coopératives autorisées de synchroniser les scellés de formats supplémentaires déjà présents en base, en plus des scellés historiques, avec la pagination habituelle. Les quatre millions de numéros ne sont pas matérialisés en base : la regex et les plages permettent la validation locale, et un code autorisé est créé à son premier usage. Les codes présents en base sont diffusés sans changement de longueur.

Le client doit enregistrer la règle et les plages avec le contexte de la coopérative, supprimer ces informations lorsque la réponse ne les contient plus, puis les utiliser pour les achats hors ligne. À la synchronisation, le serveur contrôle à nouveau l'autorisation avant l'écriture de l'achat ; un achat sur un format supplémentaire synchronisé après révocation est refusé avec une erreur de validation 422. Une révocation ne peut pas être connue d'un appareil déconnecté avant sa reconnexion.

Le code TPE ne figure pas dans ce dépôt. Son adaptation au contrat, le téléchargement paginé des scellés, l'actualisation des statuts et la validation sur appareil restent à réaliser/vérifier dans son projet avant une mise en production complète. Les anciens clients qui ignorent les nouveaux champs continuent leur fonctionnement historique, mais ne deviennent pas compatibles avec les formats supplémentaires sans adaptation.

## Contrôles couverts dans le backend

- Achats directs et synchronisés, dépôts vente directs et synchronisés : contrôle avant création d'achat ou paiement.
- Scan de chargement, réception, constitution depuis les achats : autorisation également exigée pour les scellés déjà présents.
- Réception et chargement différés : nouvelle vérification dans les jobs avant les écritures.
- Attribution unitaire ou par plage : contrôle du destinataire, y compris via les modèles utilisés par les imports et écrans existants.
- Imports : conservation des 11 chiffres ; pas de remplissage à 14 chiffres.
- Rapport des créations automatiques : préfixe et longueur de séquence définis par la configuration du format.

## Vérification

Les nouveaux tests couvrent plusieurs formats de même longueur, les plages discontinues, les bornes, les formats invalides, les autorisations, l'achat direct et synchronisé, la recréation au scan, les attributions, le contrat API des deux générations de TPE et une seule lecture d'autorisation pour un lot de 1 000 codes après chargement du registre. Les tests Livewire ajoutés couvrent les accès aux trois composants (liste, édition, suppression), la sauvegarde, les regex et bornes invalides, la révocation, l'isolation des règles, les longueurs protégées, la recherche et la suppression sans réactivation du format initial.

Dans l'environnement de test décrit par `tests/README.md`, migrer exclusivement la base dédiée `setbc_testing`, puis lancer :

```sh
vendor/bin/phpunit tests/Unit/Sealed tests/Feature/Sealed tests/Feature/Api/SealedInfosTest.php tests/Feature/Api/SealedEncodingTest.php tests/Feature/Api/PurchaseStoreCharacterizationTest.php tests/Feature/Chargement
```

Ne pas utiliser `migrate:fresh` : le schéma historique présente du drift documenté. À la livraison de cette modification, la vérification locale disponible est la syntaxe PHP, le contrôle du diff et un contrôle exhaustif de la regex pour les séquences 0 à 2 000 001 des deux années (avec cas invalides supplémentaires). Les tests Laravel/MySQL n'ont pas pu être exécutés ici : `vendor/autoload.php` est absent. Aucune migration ni opération sur une base existante n'a été effectuée.
