<?php

namespace App\Support;

use App\Models\Agribusiness;
use App\Models\User;

/**
 * ============================================================================
 *  QUELLES COOPÉRATIVES ONT ACCÈS À L'ACHAT INTEROPÉRABILITÉ (MOBILE MONEY) ?
 * ============================================================================
 *
 * La liste `interoperabilite.cooperatives_ouvertes` (config/interoperabilite.php,
 * références des coopératives) dit QUI est ouvert, comme
 * `chargement.depuis_achats_cooperatives` pour le chargement sans scan :
 * absente de la liste = refusée. Liste vide = aucune coopérative ouverte.
 *
 * ⚠️ LES RÉFÉRENCES SONT NORMALISÉES DES DEUX CÔTÉS (majuscules, espaces).
 * Le chargement sans scan ne met en majuscules que la référence lue en base :
 * une référence écrite en minuscules dans sa config n'est jamais reconnue. Ici,
 * la config et la base passent par la même normalisation.
 *
 * ⚠️ UN COMPTE SANS COOPÉRATIVE N'EST PAS CONCERNÉ. Un compte sans
 * coopérative (PARTNER, PANELYS…) n'est pas concerné : ces comptes appellent
 * farmer-payouts sans être rattachés à une coopérative, et les bloquer
 * casserait leur parcours.
 *
 * ⚠️ CE QUI N'EST JAMAIS BLOQUÉ : les relances (payment-retry,
 * farmer-payouts/{id}/retry) et la confirmation de numéro par OTP. Une relance
 * porte sur un achat déjà engagé, dont le dépôt a parfois déjà eu lieu : la
 * bloquer laisserait un producteur sans son argent.
 *
 * Le mobile lit l'état dans GET producer-payout-status
 * (meta.interoperabilite) et oriente l'achat AVANT la pesée. Le refus côté
 * serveur (ERROR_CODE) n'est qu'un filet de sécurité.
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

    public static function coopOuverte(?Agribusiness $agribusiness): bool
    {
        // Coopérative introuvable ou sans référence : impossible de la trouver
        // dans la liste, donc fermée (même règle que le chargement sans scan).
        if ($agribusiness === null || blank($agribusiness->reference)) {
            return false;
        }

        return in_array(self::normaliser($agribusiness->reference), self::cooperativesOuvertes(), true);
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

    /** La liste de config, normalisée (majuscules, sans espaces autour, sans vides). */
    private static function cooperativesOuvertes(): array
    {
        return array_values(array_filter(
            array_map([self::class, 'normaliser'], (array) config('interoperabilite.cooperatives_ouvertes', [])),
            'strlen'
        ));
    }

    private static function normaliser($reference): string
    {
        return strtoupper(trim((string) $reference));
    }
}
