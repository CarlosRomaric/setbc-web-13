<?php

/**
 * ============================================================================
 *  LE SERVEUR MCP DE SETBC (accès de Claude aux données, pour l'équipe)
 * ============================================================================
 *
 * Claude (claude.ai, Claude Desktop, Claude Code) se connecte à https://setbc.ci/mcp
 * au nom d'un utilisateur SETBC, après une connexion OAuth (Passport). Chaque appel
 * est journalisé en entier dans mcp_logs.
 *
 * ⚠️ CE SERVEUR TOUCHE LA BASE DE PRODUCTION. Les garde-fous ne sont pas ici mais
 * dans SQL Server (comptes dédiés, GRANT/DENY) : ce fichier ne fait que régler les
 * plafonds autour.
 */
return [

    /** Interrupteur général : faux = /mcp et l'enregistrement OAuth répondent 404. */
    'enabled' => env('MCP_ENABLED', false),

    /**
     * Adresse publique du serveur — l'« issuer » OAuth et la ressource protégée.
     * Doit être exactement celle que l'utilisateur saisit dans Claude, sans « / » final.
     */
    'base_url' => rtrim(env('MCP_BASE_URL', env('APP_URL', 'http://localhost')), '/'),

    'server_name' => 'setbc',
    'server_title' => 'SETBC — données des achats bord champ',

    /**
     * Versions du protocole MCP comprises, la plus récente en premier. Un client qui
     * en demande une autre reçoit la première de la liste (c'est la règle du protocole).
     */
    'protocol_versions' => ['2025-06-18', '2025-03-26', '2024-11-05'],

    /** Le seul scope OAuth qui ouvre /mcp. */
    'scope' => 'mcp',

    /**
     * Durée de vie d'un jeton d'accès MCP, en minutes. Passport émet des jetons d'un
     * an pour TOUTE l'application (l'appli mobile en dépend) : c'est donc /mcp qui
     * refuse un jeton plus vieux que ceci, et le client MCP le renouvelle.
     */
    'access_token_minutes' => (int) env('MCP_ACCESS_TOKEN_MINUTES', 60),

    /** Au-delà, la commande mcp:expire-tokens révoque le jeton de renouvellement. */
    'refresh_token_days' => (int) env('MCP_REFRESH_TOKEN_DAYS', 30),

    /**
     * Adresses de retour acceptées à l'enregistrement d'un client (RFC 7591).
     * Motifs à la fnmatch ; « * » ne couvre que le port des adresses locales.
     */
    'redirect_uris' => [
        'https://claude.ai/api/mcp/auth_callback',
        'https://claude.com/api/mcp/auth_callback',
        // Claude Code.
        'http://localhost:*/callback',
        'http://127.0.0.1:*/callback',
        // Claude Desktop par le relais local mcp-remote (le poste appelle /mcp
        // lui-même : seul moyen tant que le pare-feu filtre l'étranger, donc les
        // serveurs d'Anthropic).
        'http://localhost:*/oauth/callback',
        'http://127.0.0.1:*/oauth/callback',
    ],

    /** Nombre maximal de clients MCP enregistrés (une barrière contre le remplissage). */
    'max_clients' => (int) env('MCP_MAX_CLIENTS', 500),

    /** Appels /mcp par minute et par utilisateur. */
    'requests_per_minute' => (int) env('MCP_REQUESTS_PER_MINUTE', 60),

    /** Enregistrements de client par heure et par adresse IP. */
    'registrations_per_hour' => (int) env('MCP_REGISTRATIONS_PER_HOUR', 10),

    /**
     * Origines de navigateur admises sur /mcp. Vide = aucune : les clients MCP
     * appellent depuis un serveur ou un poste, jamais depuis une page web, et un
     * en-tête Origin trahit une page qui tenterait d'utiliser le jeton de quelqu'un.
     */
    'allowed_origins' => [],

    /** Taille maximale d'un corps de requête JSON-RPC, en octets. */
    'max_request_bytes' => 200_000,

    /** Connexion où écrire le journal (null = connexion par défaut). */
    'log_connection' => env('MCP_LOG_CONNECTION'),

    /*
    |--------------------------------------------------------------------------
    | SQL : run_select et propose_write (App\Services\Mcp\Sql)
    |--------------------------------------------------------------------------
    |
    | Trois comptes SQL Server DÉDIÉS, créés par database/sql/mcp_logins.sql ;
    | même serveur et même base que la connexion base_connection. Un compte non
    | renseigné = outil « non configuré » : jamais de repli sur le compte de
    | l'application.
    */
    'sql' => [
        'base_connection' => env('MCP_DB_BASE_CONNECTION', 'sqlsrv'),

        'logins' => [
            'read' => ['username' => env('MCP_DB_READ_USERNAME'), 'password' => env('MCP_DB_READ_PASSWORD')],
            'read_personal' => ['username' => env('MCP_DB_READ_PERSONAL_USERNAME'), 'password' => env('MCP_DB_READ_PERSONAL_PASSWORD')],
            'write' => ['username' => env('MCP_DB_WRITE_USERNAME'), 'password' => env('MCP_DB_WRITE_PASSWORD')],
        ],

        /**
         * Le serveur de production se reconnaît à SERVERPROPERTY('MachineName')
         * (@@SERVERNAME, périmé, y dit SETBC-QUAL). Il est refusé tant que
         * MCP_ALLOW_PRODUCTION_DB n'est pas vrai — à ne poser QUE sur prodccc.
         */
        'production_machine' => env('MCP_PRODUCTION_MACHINE', 'SETBC-PROD'),
        'allow_production' => (bool) env('MCP_ALLOW_PRODUCTION_DB', false),

        /**
         * Vrai = accepter un compte de lecture qui pourrait écrire (ou un compte
         * d'écriture qui pourrait changer la structure). Les lectures restent
         * annulées, mais les DENY sur les données personnelles ne protègent plus.
         * À n'utiliser qu'en QA, le temps de créer les comptes.
         */
        'accept_privileged_login' => (bool) env('MCP_ACCEPT_PRIVILEGED_LOGIN', false),

        'query_timeout' => (int) env('MCP_SQL_QUERY_TIMEOUT', 10),   // secondes
        'lock_timeout_ms' => 2000,
        'max_rows' => 500,                                           // lignes rendues par run_select
        // Pentest V1 : plafonds par utilisateur, contre l'aspiration de la base par un jeton volé.
        'queries_per_hour' => (int) env('MCP_SQL_QUERIES_PER_HOUR', 300),
        'rows_per_day' => (int) env('MCP_SQL_ROWS_PER_DAY', 20000),
        // Volume rendu à Claude (caractères) : FOR JSON ou STRING_AGG tiennent une table en une ligne.
        'chars_per_day' => (int) env('MCP_SQL_CHARS_PER_DAY', 2000000),
        'max_result_chars' => 60000,                                 // texte rendu à Claude
        'slots' => (int) env('MCP_SQL_SLOTS', 3),                    // requêtes simultanées, tous processus
        'queue_wait' => 5,                                           // secondes d'attente d'un créneau

        // Décision D8 (19/10/2026) : un chargement complet compte jusqu'à ~1000 sacs.
        'max_rows_per_statement' => 1000,
        'max_rows_per_proposal' => 3000,
    ],
];
