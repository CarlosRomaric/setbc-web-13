# Copie locale des catalogues du Conseil (SICOPS / SYDORE)

Recopie **en lecture seule** les catalogues du Conseil dans deux bases MySQL locales,
`sicops` et `sydore`. Aucune écriture n'est faite côté SQL Server : le script
n'émet que des `SELECT`, à travers `OPENQUERY` sur le serveur lié.

## Pourquoi

Le référentiel n'est joignable que par VPN, et chaque requête traverse un serveur
lié qui n'est pas rapide. Travailler dessus en direct rend toute mise au point
pénible, et fait porter à un système tiers le coût de nos essais. Avec une copie
locale, la calibration des départements et l'analyse des données se font hors
ligne, autant de fois que nécessaire.

## Lancer

```bash
# VPN actif (route vers 10.100.10.x)
python3 -m venv .venv && ./.venv/bin/pip install python-tds pymysql
./.venv/bin/python schema_dump.py    # relit le schéma distant -> schema.json
./.venv/bin/python backup_ccc.py     # recrée et remplit sicops + sydore
```

`backup_ccc.py` fait un `DROP TABLE IF EXISTS` puis recrée : relancer le script
rafraîchit la copie. Il ne touche **que** les bases `sicops` et `sydore` — jamais
`setbc` ni `setbc_testing`.

## Où sont les identifiants

Nulle part dans ce dossier. `_conn.py` les lit à la volée :

- **SQL Server** : bloc `# DB_CONNECTION=sqlsrv` **commenté** de `~/Herd/setbc/.env`
  (hôte `10.100.10.12`, login `setbc_qa`). ⚠️ Ce bloc étant commenté, on ne peut pas
  chercher naïvement `DB_USERNAME=` : la première occurrence du fichier est celle de
  MySQL, active, et vaut `root`. Le parseur isole le bloc qui suit `DB_CONNECTION=sqlsrv`.
- **MySQL local** : `DB_PASSWORD` du même fichier.

## ⚠️ Ce que cette copie est, et n'est pas

Le serveur lié atteint depuis `10.100.10.12` s'appelle **`DATA-VM-TEST.CAFECACAO.CI`**,
et non `DATA-VM-2.CAFECACAO.CI` décrit dans `docs/linked-servers/`. **C'est un jeu de
données de TEST, nettement plus creux que la production** :

| Table | Ici (TEST) | Production (doc du 24/08) |
|---|---:|---:|
| `OPERATEURS` | 12 308 | 12 516 |
| `agrement_op` | 9 580 | 9 787 |
| `CAMP_PIST_OPERAT` | 14 304 | 49 127 |
| `CAMP_MAG_OPERAT` | 7 765 | 18 288 |
| `CAM_GERANT_OP` | **95** | 7 349 |
| `GERANT_OP` | **20** | 7 674 |
| `PISTEUR` | **34** | 48 952 |
| `MAGASIN_OPERATEUR` | *absente* | 26 838 |
| `SYDORE.taux` | *absente* | 8 (illisible) |

Conséquence directe pour `ccc:import-agrements` : avec 20 gérants pour 12 308
opérateurs, presque tous les candidats seraient écartés en `gerant_introuvable`.
Cette copie sert à **calibrer et analyser**, pas à estimer des volumes réels.
