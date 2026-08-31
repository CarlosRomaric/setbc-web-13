<?php

use Illuminate\Support\Str;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for all database work. Of course
    | you may use many connections at once using the Database library.
    |
    */

    'default' => env('DB_CONNECTION', 'mysql'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Here are each of the database connections setup for your application.
    | Of course, examples of configuring each database platform that is
    | supported by Laravel is shown below to make development simple.
    |
    |
    | All database work in Laravel is done through the PHP PDO facilities
    | so make sure you have the driver for your particular database of
    | choice installed on your machine before you begin development.
    |
    */

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DATABASE_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DATABASE_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'forge'),
            'username' => env('DB_USERNAME', 'forge'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'mysql_push' => [
            'driver' => 'mysql',
            'url' => env('DATABASE_URL'),
            'host' => env('DB_PUSH_HOST', '10.10.2.29'),
            'port' => env('DB_PUSH_PORT', '3306'),
            'database' => env('DB_PUSH_DATABASE', 'core_integration_services_db'),
            'username' => env('DB_PUSH_USERNAME', 'ifleifel'),
            'password' => env('DB_PUSH_PASSWORD', '}f_ViHQj;[24PlUeEuax'),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DATABASE_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'forge'),
            'username' => env('DB_USERNAME', 'forge'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'schema' => 'public',
            'sslmode' => 'prefer',
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DATABASE_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'forge'),
            'username' => env('DB_USERNAME', 'forge'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,

            /*
            | Réglage jusqu'ici porté par une modification locale du serveur de
            | production, donc invisible du dépôt et réappliquée à la main à
            | chaque déploiement. Il est remonté ici : les valeurs par défaut
            | reproduisent exactement ce que la production utilisait.
            |
            | Depuis ODBC Driver 18, le chiffrement est actif PAR DÉFAUT et le
            | certificat du serveur est VÉRIFIÉ. Celui de ce SQL Server est
            | auto-signé : sans ces deux clés, la connexion échoue sur
            | « certificate verify failed » alors que les identifiants sont bons.
            */
            'encrypt' => env('DB_ENCRYPT', 'yes'),
            'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', true),
        ],

        /*
        | Connexion dédiée à la reprise des agréments du Conseil (SICOPS/SYDORE).
        |
        | Elle vise le MÊME SQL Server que l'application en production : c'est là
        | qu'est définie la passerelle vers le serveur lié DATA-VM-2, et on ne
        | peut l'emprunter que depuis cette machine. La séparer n'en fait pas une
        | autre base — elle lui donne ses PROPRES identifiants (idéalement un
        | compte en lecture seule), son propre délai d'attente, et la possibilité
        | d'être coupée sans toucher aux variables DB_* de l'application.
        |
        | ⚠️ AUCUNE VALEUR PAR DÉFAUT ICI, ET SURTOUT AUCUN MOT DE PASSE.
        | La connexion « mysql_push » ci-dessus porte, elle, un identifiant et un
        | mot de passe en clair écrits dans le dépôt. C'est un défaut, pas un
        | modèle : tout ce qui est versionné est lu par tous ceux qui ont accès
        | au dépôt, aujourd'hui et pour toujours. Ici, rien ne fonctionne tant
        | que le .env du serveur n'a pas été renseigné — et c'est très bien ainsi.
        |
        | Le délai est généreux : le saut par le serveur lié n'est pas rapide,
        | et la relecture complète de agrement_op passe par ce tuyau.
        */
        'sqlsrv_ccc' => [
            'driver' => 'sqlsrv',
            'host' => env('DB_CCC_HOST'),
            'port' => env('DB_CCC_PORT', '1433'),
            'database' => env('DB_CCC_DATABASE'),
            'username' => env('DB_CCC_USERNAME'),
            'password' => env('DB_CCC_PASSWORD'),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,

            /*
            | Depuis ODBC Driver 18, le chiffrement est actif PAR DÉFAUT et le
            | certificat du serveur est VÉRIFIÉ. Celui du SQL Server qui porte la
            | passerelle vers DATA-VM-2 est auto-signé : sans ces deux clés, la
            | connexion échoue sur « certificate verify failed » alors même que
            | les identifiants sont bons. La connexion « sqlsrv » ci-dessus porte
            | déjà le même réglage ; sqlsrv_ccc, ajoutée plus tard, l'avait perdu.
            */
            'encrypt' => env('DB_CCC_ENCRYPT', 'yes'),
            'trust_server_certificate' => env('DB_CCC_TRUST_SERVER_CERTIFICATE', true),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run in the database.
    |
    */

    'migrations' => 'migrations',

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as APC or Memcached. Laravel makes it easy to dig right in.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug(env('APP_NAME', 'laravel'), '_').'_database_'),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'password' => env('REDIS_PASSWORD', null),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'password' => env('REDIS_PASSWORD', null),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
        ],

    ],

];
