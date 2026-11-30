<?php

namespace App\Support;

use App\Models\Agribusiness;
use App\Models\User;

/**
 * ============================================================================
 *  QUELLES COOPÉRATIVES ONT ACCÈS À L'ACHAT INTEROPÉRABILITÉ (MOBILE MONEY) ?
 * ============================================================================
 *
 * Une colonne : agribusinesses.interop_ouvert (1 = ouvert, défaut). On ouvre ou
 * ferme une coopérative depuis Nova, fiche Coopérative, sans redéploiement.
 *
 * ⚠️ SEULE UNE COOPÉRATIVE EXPLICITEMENT FERMÉE EST BLOQUÉE. Un compte sans
 * coopérative (PARTNER, PANELYS…) n'est pas concerné : ces comptes appellent
 * farmer-payouts sans être rattachés à une coopérative, et les bloquer
 * casserait leur parcours. Ce réglage pilote un déploiement par coopérative,
 * il ne remplace pas l'authentification.
 *
 * ⚠️ CE QUI N'EST JAMAIS BLOQUÉ : les relances (payment-retry,
 * farmer-payouts/{id}/retry) et la confirmation de numéro par OTP. Une relance
 * porte sur un achat déjà engagé, dont le dépôt a parfois déjà eu lieu : la
 * bloquer laisserait un producteur sans son argent.
 *
 * Le mobile lit l'état dans GET producer-payout-status (data.cooperative_ouverte
 * et data.parcours) et oriente l'achat AVANT la pesée. Le refus côté serveur
 * (ERROR_CODE) n'est qu'un filet de sécurité.
 */
class InteroperabiliteAccess
{
    /** Code stable renvoyé au mobile : il branche dessus. Ne pas le renommer. */
    public const ERROR_CODE = 'INTEROP_COOP_FERMEE';

    public const MESSAGE = "L'achat Mobile Money n'est pas ouvert a votre cooperative. "
        . "Faites un achat direct.";

    public const PARCOURS_INTEROPERABILITE = 'INTEROPERABILITE';
    public const PARCOURS_DIRECT = 'DIRECT';

    public static function autorise(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if (empty($user->agribusiness_id)) {
            return true;
        }

        return self::coopOuverte($user->agribusiness);
    }

    /** Coopérative introuvable = pas de fermeture connue : on laisse ouvert. */
    public static function coopOuverte(?Agribusiness $agribusiness): bool
    {
        if ($agribusiness === null) {
            return true;
        }

        // null : ligne chargée avant la migration ou sans la colonne -> ouvert.
        return $agribusiness->interop_ouvert === null || (bool) $agribusiness->interop_ouvert;
    }

    public static function parcours(?User $user): string
    {
        return self::autorise($user) ? self::PARCOURS_INTEROPERABILITE : self::PARCOURS_DIRECT;
    }

    /** La réponse de refus, au format des autres refus de l'API achat. */
    public static function refus(): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'success' => false,
            'error_code' => self::ERROR_CODE,
            'message' => self::MESSAGE,
            'meta' => [],
        ], 400);
    }
}
