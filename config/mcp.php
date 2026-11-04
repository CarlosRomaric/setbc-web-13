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
];
