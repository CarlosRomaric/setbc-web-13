# Tests — mise en place

Base de test : **MySQL `setbc_testing`**, isolée de la base de dev.
Les tests réutilisent la connexion `mysql` (le code détecte le SGBD via le NOM
de connexion `mysql`) mais pointée sur `setbc_testing` — voir [phpunit.xml](../phpunit.xml).

## 1. Créer / réinitialiser la base de test

Le schéma `migrate:fresh` **ne peut pas** reconstruire la base (drift historique :
p.ex. `chargement_items.sealed_id` n'est ajouté par aucune migration). On clone
donc la structure réelle depuis la base de dev `setbc_web`.

```bash
MYSQL=/c/laragon/bin/mysql/<version>/bin/mysql.exe
DUMP=/c/laragon/bin/mysql/<version>/bin/mysqldump.exe

# 1. base vide
"$MYSQL" -u root -e "DROP DATABASE IF EXISTS setbc_testing; CREATE DATABASE setbc_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 2. structure de toutes les tables (sans données) + table migrations (avec données)
"$DUMP" -u root --no-data --routines --events setbc_web            | "$MYSQL" -u root setbc_testing
"$DUMP" -u root --no-create-info setbc_web migrations              | "$MYSQL" -u root setbc_testing

# 3. appliquer les migrations éventuellement postérieures au clone
DB_CONNECTION=mysql DB_DATABASE=setbc_testing php artisan migrate --force
```

> `DB_CONNECTION=mysql` est important : les migrations Passport (oauth_*) ciblent
> `config('passport.storage.database.connection') = env('DB_CONNECTION')`.

## 2. Lancer les tests

```bash
php artisan test           # ou : vendor/bin/phpunit
vendor/bin/phpunit tests/Unit/Api/SealedArchiveVersionTest.php   # un seul fichier
```

## 3. Conventions

- **Isolation** : les tests touchant la base utilisent le trait
  `Illuminate\Foundation\Testing\DatabaseTransactions` (rollback après chaque test).
  On n'utilise **pas** `RefreshDatabase` (il relancerait `migrate:fresh`, cassé par
  le drift). La base doit donc être pré-migrée (étape 1).
- **Tests unitaires purs** (logique sans DB) : étendre `PHPUnit\Framework\TestCase`.
- **Tests avec DB / app** : étendre `Tests\TestCase`.
- **Factories** : `database/factories/` — entités cœur disponibles :
  Speculation, Year, Delegation, Agribusiness, User, Farmer, Sealed, Purchase.
  (Payment, Lot : à créer avec leur premier test — cf. plan Phase 1.)
- **Ne jamais** viser la base de dev/prod : `phpunit.xml` force `DB_DATABASE=setbc_testing`.
```
