<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  QUI PEUT CONSTITUER UN CHARGEMENT DEPUIS LES ACHATS (SANS SCAN)
 * ============================================================================
 *
 * Une seule permission, rattachée au départ au rôle ADG — le « Gestionnaire de
 * chargement » (voir ChargementDepuisAchatsPermissionSeeder) :
 *
 *   CHARGEMENT DEPUIS ACHATS -> le bouton « Constituer depuis les achats »,
 *                               l'écran de sélection et la validation.
 *
 * ⚠️ UNE PERMISSION À PART, ET NON « CHARGEMENT AJOUT ». Réutiliser la
 * permission de création aurait ouvert ce mode à TOUS les rôles qui créent déjà
 * des chargements, sans que personne ne l'ait décidé. Ici l'accès se donne
 * rôle par rôle, dans l'écran de gestion des rôles, sans redéploiement.
 *
 * ⚠️ CETTE CHAÎNE EST UN IDENTIFIANT EN BASE. Chaque ligne de la table
 * `permissions` devient un Gate au démarrage (AuthServiceProvider). La
 * renommer ici sans la renommer en base retirerait l'accès à tout le monde,
 * sans erreur visible : le bouton disparaîtrait, voilà tout.
 *
 * ⚠️ ET LA COOPÉRATIVE DOIT ÊTRE OUVERTE. La permission dit QUI ; la liste
 * `chargement.depuis_achats_cooperatives` (config/chargement.php, références
 * des coopératives) dit OÙ.
 */
class ChargementDepuisAchatsAccess
{
    public const PERMISSION = 'CHARGEMENT DEPUIS ACHATS';

    /** Les permissions du module — lues par le seeder, pour qu'il n'en oublie aucune. */
    public const ALL = [
        self::PERMISSION,
    ];

    /**
     * Le contrôle complet : la permission, un compte rattaché à une coopérative,
     * et cette coopérative dans la liste de config/chargement.php.
     */
    public static function autorise(?User $user): bool
    {
        return $user !== null
            && $user->can(self::PERMISSION)
            && self::coopOuverte($user->agribusiness_id);
    }

    public static function coopOuverte($agribusinessId): bool
    {
        if (empty($agribusinessId)) {
            return false;
        }

        $reference = DB::table('agribusinesses')->where('id', (string) $agribusinessId)->value('reference');

        return $reference !== null
            && in_array(strtoupper(trim($reference)), (array) config('chargement.depuis_achats_cooperatives', []), true);
    }
}
