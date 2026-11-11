# Règles de scellés par regex

## Gestion dans le BO

La page Livewire **Gestion des scellés → Règles des scellés** (`/gestion-scelles/formats`) est accessible aux rôles ADMINISTRATEUR et DEVELOPER via `manageSealedFormats`.

Le tableau affiche ID, Regex et Nombre de coopératives, avec recherche, pagination et actions de modification/suppression. L'ajout et la modification utilisent une modal à deux volets : Format du scellé et Coopératives.

Le formulaire contient uniquement :

- le nom de la règle ;
- la regex ancrée de `^` à `$`, sans délimiteurs ;
- le nombre de chiffres du format ;
- les coopératives habilitées, recherchables par nom, référence ou sigle.

Il n'y a plus de saisie de préfixe ni de plages. La longueur sert à identifier le format ; la conformité du code est déterminée par la regex. Le moteur serveur exige une correspondance sur le code entier et borne le travail de PCRE. Les codes restent des chaînes de chiffres, avec leurs zéros initiaux.

La longueur d'une règle existante reste fixe. Le format historique à 14 chiffres conserve sa validation dédiée et ne peut pas être redéfini par cet écran. Les formats supplémentaires peuvent compter de 1 à 18 chiffres.

Le format initial `order_year_country_sequence` compte 11 chiffres : année de commande, pays, numéro d'ordre. Sa regex encode directement les limites métier confirmées :

```text
^(?:25|26)01(?!0000000)(?:[01][0-9]{6}|2000000)$
```

Une coopérative peut utiliser plusieurs règles, y compris de même longueur. Une règle sans coopérative sélectionnée n'accorde aucune habilitation. Les règles et habilitations sont enregistrées dans une même transaction.

## Stockage et suppression

Les règles sont stockées dans `sealed_formats`. Une définition en base prime sur `config/sealed-formats.php`. Les clés restent indépendantes du nom d'une entreprise. Le registre est chargé une fois par requête ou tâche, sans cache persistant entre les opérations.

Les anciennes colonnes `prefix_length` et `ranges` sont conservées pour compatibilité du schéma. Elles ne sont plus des critères de validation et ne sont plus exposées dans le contrat mobile. Les nouvelles règles reçoivent des valeurs techniques neutres pour ces colonnes ; aucune migration de suppression de données n'est nécessaire pour cette simplification.

La suppression est confirmée dans une modal. Elle retire les habilitations et désactive la règle (`is_active = false`). La définition reste conservée pour réserver sa longueur, préserver les historiques et empêcher une réactivation involontaire de la configuration initiale.

Les migrations de création des règles et d'ajout de `is_active` doivent être appliquées avant le déploiement. Redémarrer les workers de queue selon la procédure habituelle.

## Autorisations et opérations

`sealed_format_authorizations` associe un identifiant de coopérative (`agribusinesses.id`, pas sa référence SC…) à une clé de règle. L'autorisation est exigée pour les achats, dépôts vente, réceptions et chargements, y compris pour les scellés déjà présents. Les jobs la revérifient à leur exécution.

Un scellé conforme peut être créé à son premier usage autorisé. La suppression ou la révocation ne supprime pas les achats déjà enregistrés. Une opération en cours conserve sa lecture des règles et autorisations ; les opérations suivantes relisent la configuration applicable.

Les anciens écrans et imports d'attribution par plage restent dédiés au fonctionnement historique. Un format supplémentaire géré par regex ne s'attribue pas parallèlement par plage : ses coopératives sont choisies dans la modal de gestion de la règle.

Le rapport des carnets historiques à générer exclut les formats supplémentaires par regex, qui n'ont pas de préfixe ni de carnet théorique à reconstituer.

## Contrat mobile

Appeler `GET /api/v1/scelles-series/infos` à la connexion et à la synchronisation. `status` et `base` gardent leur contrat historique : `base` est une chaîne avant la version 1.27.0 et un tableau pour les versions suivantes.

Uniquement pour une coopérative habilitée, la réponse contient les champs supplémentaires suivants (extrait) :

```json
{
  "regex": "^(?:25|26)01(?!0000000)(?:[01][0-9]{6}|2000000)$",
  "sealed_formats": {
    "order_year_country_sequence": {
      "length": 11,
      "regex": "^(?:25|26)01(?!0000000)(?:[01][0-9]{6}|2000000)$"
    }
  }
}
```

`sealed_formats` contient uniquement les règles autorisées ; `regex` combine leurs expressions. Les champs `sealed_ranges`, `ranges` et `prefix_length` ne font plus partie du contrat de ces règles. Le mobile vérifie la longueur et la correspondance complète à une regex autorisée, en conservant sa validation historique en parallèle. Il ne doit plus exiger d'appartenance à une plage.

Conserver les règles localement par coopérative pour les opérations hors ligne. Une réponse réussie remplace les règles précédentes ; une erreur réseau ne les révoque pas. Si les champs supplémentaires sont absents d'une réponse réussie, retirer les habilitations supplémentaires locales. Ne jamais réutiliser les habilitations d'une autre coopérative lors d'un changement de compte.

Le serveur contrôle à nouveau les habilitations avant l'enregistrement d'un achat synchronisé. Une opération hors ligne synchronisée après révocation peut être refusée avec une erreur 422 : conserver l'opération locale, afficher le motif et ne pas la marquer comme synchronisée.

Les séries compactées historiques restent séparées des formats supplémentaires. Pour les listes de scellés, SQL présélectionne les longueurs candidates ; PHP applique la regex exacte sur les résultats avant de les exposer. Cette méthode évite de parcourir et compter tout le stock pour chaque page sur SQL Server, qui n'exécute pas PCRE. Les métadonnées de pagination correspondent au parcours des candidats : une page filtrée peut être vide. Le mobile doit suivre `links.next`, ou `current_page < last_page` pour les réponses paginées sans liens, jusqu'à la fin du parcours ; ne pas arrêter la synchronisation uniquement sur une page vide.

Le code TPE n'est pas présent dans ce dépôt. La compatibilité de son moteur de regex et les parcours en ligne/hors ligne restent à vérifier dans son projet.

## Vérification

Les tests couvrent les bornes encodées par la regex initiale, les règles de même longueur, l'absence de contrainte issue des anciennes plages, les autorisations, les opérations d'achat et de chargement, le contrat API, les modals Livewire et la suppression sans réactivation de règle.

Dans l'environnement décrit par `tests/README.md`, utiliser exclusivement la base dédiée `setbc_testing` et lancer :

```sh
vendor/bin/phpunit tests/Unit/Sealed tests/Feature/Sealed tests/Feature/Api/SealedInfosTest.php tests/Feature/Api/SealedEncodingTest.php tests/Feature/Api/PurchaseStoreCharacterizationTest.php tests/Feature/Chargement
```

Ne pas utiliser `migrate:fresh` : le schéma historique présente du drift documenté. Les tests Laravel et MySQL ne peuvent pas être exécutés dans l'environnement local actuel, où `vendor/autoload.php` est absent. Aucune opération sur une base existante n'a été effectuée.
