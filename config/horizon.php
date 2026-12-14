<?php

use Illuminate\Support\Str;

return [

    /*
    |--------------------------------------------------------------------------
    | Horizon Domain
    |--------------------------------------------------------------------------
    |
    | This is the subdomain where Horizon will be accessible from. If this
    | setting is null, Horizon will reside under the same domain as the
    | application. Otherwise, this value will serve as the subdomain.
    |
    */

    'domain' => env('HORIZON_DOMAIN'),

    /*
    |--------------------------------------------------------------------------
    | Horizon Path
    |--------------------------------------------------------------------------
    |
    | This is the URI path where Horizon will be accessible from. Feel free
    | to change this path to anything you like. Note that the URI will not
    | affect the paths of its internal API that aren't exposed to users.
    |
    */

    'path' => env('HORIZON_PATH', 'horizon'),

    /*
    |--------------------------------------------------------------------------
    | Horizon Redis Connection
    |--------------------------------------------------------------------------
    |
    | This is the name of the Redis connection where Horizon will store the
    | meta information required for it to function. It includes the list
    | of supervisors, failed jobs, job metrics, and other information.
    |
    */

    'use' => 'default',

    /*
    |--------------------------------------------------------------------------
    | Horizon Redis Prefix
    |--------------------------------------------------------------------------
    |
    | This prefix will be used when storing all Horizon data in Redis. You
    | may modify the prefix when you are running multiple installations
    | of Horizon on the same server so that they don't have problems.
    |
    */

    'prefix' => env(
        'HORIZON_PREFIX',
        Str::slug(env('APP_NAME', 'laravel'), '_').'_horizon:'
    ),

    /*
    |--------------------------------------------------------------------------
    | Horizon Route Middleware
    |--------------------------------------------------------------------------
    |
    | These middleware will get attached onto each Horizon route, giving you
    | the chance to add your own middleware to this list or change any of
    | the existing middleware. Or, you can simply stick with this list.
    |
    */

    // two-factor : second facteur exigé (revue appsec, pentest V3 / V8).
    'middleware' => ['web', 'two-factor'],

    /*
    |--------------------------------------------------------------------------
    | Queue Wait Time Thresholds
    |--------------------------------------------------------------------------
    |
    | This option allows you to configure when the LongWaitDetected event
    | will be fired. Every connection / queue combination may have its
    | own, unique threshold (in seconds) before this event is fired.
    |
    */

    'waits' => [
        'redis:default' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Job Trimming Times
    |--------------------------------------------------------------------------
    |
    | Here you can configure for how long (in minutes) you desire Horizon to
    | persist the recent and failed jobs. Typically, recent jobs are kept
    | for one hour while all failed jobs are stored for an entire week.
    |
    */

    'trim' => [
        'recent' => 60,
        'pending' => 60,
        'completed' => 60,
        'recent_failed' => 10080,
        'failed' => 10080,
        'monitored' => 10080,
    ],

    /*
    |--------------------------------------------------------------------------
    | Metrics
    |--------------------------------------------------------------------------
    |
    | Here you can configure how many snapshots should be kept to display in
    | the metrics graph. This will get used in combination with Horizon's
    | `horizon:snapshot` schedule to define how long to retain metrics.
    |
    */

    'metrics' => [
        'trim_snapshots' => [
            'job' => 24,
            'queue' => 24,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Fast Termination
    |--------------------------------------------------------------------------
    |
    | When this option is enabled, Horizon's "terminate" command will not
    | wait on all of the workers to terminate unless the --wait option
    | is provided. Fast termination can shorten deployment delay by
    | allowing a new instance of Horizon to start while the last
    | instance will continue to terminate each of its workers.
    |
    */

    'fast_termination' => false,

    /*
    |--------------------------------------------------------------------------
    | Memory Limit (MB)
    |--------------------------------------------------------------------------
    |
    | This value describes the maximum amount of memory the Horizon master
    | supervisor may consume before it is terminated and restarted. For
    | configuring these limits on your workers, see the next section.
    |
    */

    'memory_limit' => 64,

    /*
    |--------------------------------------------------------------------------
    | Queue Worker Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may define the queue worker settings used by your application
    | in all environments. These supervisors and settings handle all your
    | queued jobs and will be provisioned by Horizon during deployment.
    |
    */

    'defaults' => [
        'supervisor-1' => [
            'connection' => 'redis',
            'queue' => ['default', 'jobs', 'sms', 'mail', 'import', 'importProcess', 'chargement', 'farmer-sync', 'farmer-payouts'],
            'balance' => 'auto',
            'maxProcesses' => 5,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 128,
            'tries' => 3,
            'timeout' => 60,
            'nice' => 0,
        ],

        /*
        |----------------------------------------------------------------------
        | Les vérifications d'achats (magasinier), sur leur propre file
        |----------------------------------------------------------------------
        |
        | ⚠️ POURQUOI (12/12/2026). Le mobile renvoie le chargement entier à
        | chaque passage : un job porte des centaines de sacs. Sur la file
        | commune (60 s) ces jobs étaient tués, rejoués, et occupaient les
        | processus des SMS et des mails ; 14 743 jobs s'étaient accumulés.
        |
        | Le timeout reste sous le « retry_after » de la connexion redis
        | (1250 s, config/queue.php), sinon un job serait confié à un second
        | worker pendant qu'il tourne encore.
        */
        'supervisor-purchases' => [
            'connection' => 'redis',
            'queue' => ['purchases'],
            'balance' => 'simple',
            'maxProcesses' => 3,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 256,
            'tries' => 2,
            'timeout' => 300,
            'nice' => 0,
        ],

        /*
        |----------------------------------------------------------------------
        | Les extractions Excel, sur leur propre file
        |----------------------------------------------------------------------
        |
        | ⚠️ POURQUOI UNE FILE À PART, ET NON UN TIMEOUT PLUS LONG SUR LA FILE
        | COMMUNE.
        |
        | Une extraction est LONGUE par nature : elle parcourt des dizaines de
        | milliers d'achats. Sur la file commune, elle occuperait un des cinq
        | processus pendant tout ce temps, retardant les SMS, les mails et les
        | synchronisations qui, eux, doivent partir tout de suite.
        |
        | ⚠️ « tries » = 1, ET C'EST DÉLIBÉRÉ.
        |
        | Avec les 3 tentatives de la file commune, une extraction trop longue
        | était tuée à 60 s puis REJOUÉE DEUX FOIS — trois minutes de worker
        | gaspillées, et l'utilisateur ne recevait ni fichier ni explication.
        | Rejouer à l'identique un traitement déterministe qui a manqué de temps
        | ne peut pas mieux se passer la fois suivante. On échoue donc une bonne
        | fois, et PurchaseExportDataJob::failed() prévient le demandeur.
        |
        | ⚠️ Le « retry_after » de la connexion redis (config/queue.php) vaut 1250
        | secondes : il DOIT rester supérieur à ce timeout, sans quoi la file
        | redistribuerait le job à un second worker pendant qu'il travaille
        | encore, et l'utilisateur recevrait deux fichiers identiques.
        */
        'supervisor-exports' => [
            'connection' => 'redis',
            'queue' => ['exports'],
            'balance' => 'auto',
            'maxProcesses' => 2,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 128,
            'tries' => 1,
            'timeout' => 600,
            'nice' => 0,
        ],
    ],

    'environments' => [
        'production' => [
            'supervisor-1' => [
                'maxProcesses' => 10,
                'balanceMaxShift' => 1,
                'balanceCooldown' => 3,
            ],
        ],

        'local' => [
            'supervisor-1' => [
                'maxProcesses' => 5,
            ],
        ],
    ],
];
