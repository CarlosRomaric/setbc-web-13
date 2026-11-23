<?php

namespace App\Http\Middleware;

use App\Services\Push\PushPaymentSwitch;
use Closure;
use Illuminate\Http\Request;

/**
 * Refuse la création d'un dépôt-vente tant que les paiements Push sont coupés
 * depuis le portail développeur : un dépôt-vente ne peut se solder que par
 * Push, en ouvrir un reviendrait à promettre un paiement impossible.
 *
 * ⚠️ CE CONTRÔLE DOIT PASSER AVANT « custom_rate_limiter_dv ».
 * PreventSameRequestDepotVente pose depotvente_request:{id} dans Redis, sans
 * expiration, AVANT le contrôleur. Un refus prononcé dans le contrôleur
 * laisserait la clé : une fois les paiements rétablis, le mobile renverrait
 * la même pesée et recevrait 429 pour toujours. Refusée ici, la requête n'a
 * encore rien laissé derrière elle.
 *
 * Rien n'est écrit en base, ni dans paiement_failed : il n'y a ni achat ni
 * paiement, seulement une opération refusée.
 */
class BlockDepotVenteWhenPushPaymentsDisabled
{
    public function handle(Request $request, Closure $next)
    {
        if (PushPaymentSwitch::isDisabled()) {
            return response()->json([
                'success' => false,
                'message' => PushPaymentSwitch::MESSAGE . ' Le dépôt-vente est indisponible jusqu\'à leur rétablissement.',
                'meta' => [],
            ], 400);
        }

        return $next($request);
    }
}
