<?php

namespace App\Services\Mcp\Sql;

/**
 * ============================================================================
 *  TABLES ET COLONNES SECRÈTES OU PERSONNELLES
 * ============================================================================
 *
 * Reprise telle quelle de db/datamap.py du serveur du Mac mini (décision D4),
 * construite sur la structure de production. Noms en minuscules.
 *
 * ⚠️ Cette liste sert DEUX fois, et les deux doivent rester d'accord :
 *   - ici, contrôle lexical (seconde barrière) ;
 *   - dans database/sql/mcp_logins.sql, en DENY dans SQL Server (première
 *     barrière). Une colonne personnelle ajoutée en production s'ajoute AUX DEUX.
 */
final class DataMap
{
    /** Illisibles par tous : secrets, jetons, codes, journaux techniques, et le journal MCP lui-même. */
    public const BLOCKED_TABLES = [
        'password_resets', 'personal_access_tokens', 'otp_verifications',
        'oauth_access_tokens', 'oauth_refresh_tokens', 'oauth_auth_codes', 'oauth_clients',
        'oauth_personal_access_clients', 'jobs', 'failed_jobs', 'job_batches', 'authentication_log',
        'sessions', 'mcp_logs', 'mcp_proposals', 'mcp_clients',
    ];

    /**
     * Telescope (04/11/2026, décision du propriétaire) : lisible avec la seule
     * permission MCP TELESCOPE (rôle DEVELOPER), contenu compris. Le contenu
     * garde des secrets (corps des réponses de connexion, liaisons SQL…) : ils
     * sont masqués dans le résultat (SecretRedactor). La table pèse ~500 Go :
     * un filtre sur created_at est exigé (ReadGuard).
     */
    public const TELESCOPE_TABLES = ['telescope_entries', 'telescope_entries_tags', 'telescope_monitoring'];

    /** Illisibles par tous, même avec MCP DONNEES PERSONNELLES. */
    public const SECRET_COLUMNS = [
        'users' => ['password', 'remember_token', '_token'],
    ];

    /** Lisibles seulement avec la permission MCP DONNEES PERSONNELLES. */
    public const PERSONAL_COLUMNS = [
        'farmers' => ['lastname', 'firstname', 'phone', 'other_phone', 'older_phone', 'birthday', 'birth_place', 'picture', 'numpieceidentite'],
        'farmers_ko' => ['lastname', 'firstname', 'phone', 'other_phone', 'older_phone', 'birthday', 'birth_place', 'picture'],
        'farmer_mobile_money_numbers' => ['phone'],
        'farmer_payouts' => ['sender_number'],
        'purchases' => ['mobile_money_phone', 'latitude', 'longitude'],
        'plots' => ['latitude', 'longitude'],
        'verified_purchases' => ['latitude', 'longitude'],
        'recharge_requests' => ['latitude', 'longitude'],
        'users' => ['lastname', 'firstname', 'phone', 'other_phone', 'email'],
        'buyers' => ['lastname', 'firstname', 'phone', 'email', 'address'],
        'agribusinesses' => ['phone', 'email', 'manager', 'address'],
        'delegations' => ['manager_firstname', 'manager_lastname', 'manager_name', 'manager_phone', 'manager_phone_2', 'manager_email'],
        'delegue_saves' => ['lastname', 'firstname', 'phone', 'email', 'address', 'birthdate', 'birthplace'],
        'reclamations' => ['email', 'phone'],
        'support_tickets' => ['phone_number'],
        'device_infos' => ['device_phone_numbers', 'device_location_lat', 'device_location_long'],
        'agribusiness_signs' => [
            'managerfistname', 'managerlastname', 'phone', 'address', 'email',
            'picture_front_identity_document_manager', 'picture_back_identity_document_manager',
            'portrait_photo_manager', 'deleguelastname', 'deleguefirstname', 'deleguecontact',
            'delegueemail', 'deleguebirthdate', 'deleguebirthplace',
            'picture_front_identity_document_focal_point', 'picture_back_identity_document_focal_point',
            'name_pca', 'firstname_pca', 'email_pca', 'phone_pca',
            'picture_front_identity_document_pca', 'picture_back_identity_document_pca',
        ],
    ];

    /**
     * Décision D10 (19/10/2026) : les tables métier que Claude peut proposer de
     * modifier. Comptes, permissions et référentiels restent en lecture seule.
     */
    public const WRITABLE_TABLES = [
        'chargements', 'chargement_items', 'storage_chargement',
        'purchases', 'purchase_items', 'depotventes',
        'sealeds', 'agribusiness_sealeds',
        'verified_purchases', 'verified_purchase_items',
        'farmers', 'farmer_mobile_money_numbers', 'quota_farmers',
    ];

    /** Le schéma des tables SETBC (dbo ne porte que des tables vides en production). */
    public const SCHEMA = 'setbc_ci';

    /**
     * Masque les colonnes personnelles d'un résultat (lignes avant / après d'une
     * écriture) pour qui n'a pas MCP DONNEES PERSONNELLES.
     */
    public static function maskRows(string $table, array $columns, array $rows): array
    {
        $personal = self::PERSONAL_COLUMNS[$table] ?? [];
        $masked = [];
        foreach ($columns as $i => $column) {
            if (in_array(strtolower($column), $personal, true)) {
                $masked[] = $i;
            }
        }
        if ($masked === []) {
            return $rows;
        }

        return array_map(function ($row) use ($masked) {
            foreach ($masked as $i) {
                if (array_key_exists($i, $row) && $row[$i] !== null) {
                    $row[$i] = '[masqué]';
                }
            }

            return $row;
        }, $rows);
    }
}
