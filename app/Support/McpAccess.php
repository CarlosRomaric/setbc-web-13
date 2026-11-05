<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * ============================================================================
 *  QUI PEUT UTILISER LE SERVEUR MCP, ET POUR QUOI FAIRE
 * ============================================================================
 *
 * Six permissions, attribuées aux rôles dans l'écran de gestion des rôles
 * (jamais un rôle écrit en dur) :
 *
 *   MCP ACCES                 se connecter depuis Claude et lire les données,
 *                             SANS les colonnes personnelles (noms, téléphones…)
 *   MCP DONNEES PERSONNELLES  lire aussi les colonnes personnelles
 *   MCP PROPOSER              proposer une correction (rien n'est écrit)
 *   MCP CONFIRMER             confirmer, dans le back-office, SA proposition
 *   MCP JOURNAL               lire le journal de tous les appels
 *   MCP TELESCOPE             lire les tables Telescope (contenu compris, secrets
 *                             masqués) — développeurs seulement (04/11/2026)
 *
 * ⚠️ Les permissions décident ce que l'utilisateur DEMANDE ; ce que la base
 * ACCEPTE dépend du compte SQL choisi en conséquence (lecture avec ou sans
 * données personnelles, écriture limitée à quelques tables). Les deux couches
 * sont voulues : une erreur ici est rattrapée par SQL Server, et inversement.
 *
 * Gate::forUser plutôt que Gate::allows : la question se pose sur l'utilisateur
 * du jeton OAuth, qui n'est pas forcément celui de la session web.
 */
class McpAccess
{
    public const ACCESS = 'MCP ACCES';
    public const PERSONAL_DATA = 'MCP DONNEES PERSONNELLES';
    public const PROPOSE = 'MCP PROPOSER';
    public const CONFIRM = 'MCP CONFIRMER';
    public const JOURNAL = 'MCP JOURNAL';
    public const TELESCOPE = 'MCP TELESCOPE';

    public const ALL = [
        self::ACCESS,
        self::PERSONAL_DATA,
        self::PROPOSE,
        self::CONFIRM,
        self::JOURNAL,
        self::TELESCOPE,
    ];

    public static function allows(?User $user, string $permission): bool
    {
        return $user !== null && Gate::forUser($user)->allows($permission);
    }

    public static function canConnect(?User $user): bool
    {
        return static::allows($user, self::ACCESS);
    }

    public static function canReadJournal(?User $user): bool
    {
        return static::allows($user, self::JOURNAL);
    }

    /**
     * Voir TOUTES les connexions MCP, pas seulement les siennes. Réservé à ceux
     * qui lisent déjà le journal : ils voient de toute façon qui appelle quoi.
     */
    public static function canManageAllConnections(?User $user): bool
    {
        return static::canReadJournal($user);
    }
}
