<?php

namespace App\Services\MobileMoney;

use App\Models\FarmerPayout;
use App\Services\PanelysPushClient;

/**
 * ============================================================================
 *  ENVOYER UN « DÉPÔT PRODUCTEUR + VERSEMENT MOBILE MONEY » À PANELYS
 * ============================================================================
 *
 * Un seul endroit pour lancer cette opération, parce qu'elle DÉPLACE DE
 * L'ARGENT et qu'elle est appelée depuis deux parcours :
 *
 *   1. l'achat lui-même            (API mobile /purchase/store)
 *   2. la relance d'un paiement    (API mobile /payment-retry)
 *
 * Deux copies d'un code qui verse de l'argent, ce sont deux occasions de
 * diverger — et la divergence ne se verrait qu'en production, sur des sommes
 * réelles. Le second parcours n'existait d'ailleurs pas : la relance rejouait
 * un transfert PUSH (crédit de la carte du producteur) là où l'achat avait
 * promis un versement Mobile Money. Le producteur attendait de l'argent sur son
 * téléphone et le retrouvait — au mieux — sur sa carte.
 *
 * ----------------------------------------------------------------------------
 *  L'IDEMPOTENCE, ET POURQUOI LA MÊME RÈGLE VAUT DANS LES DEUX CAS
 * ----------------------------------------------------------------------------
 *
 * Une opération identique restée SANS RÉPONSE (DRAFT ou SENT) est ré-émise avec
 * la MÊME partner_reference, jamais régénérée : son sort est inconnu, et lui
 * donner une nouvelle référence risquerait de payer deux fois.
 *
 * ⚠️ Une opération dont on connaît l'échec — DEPOSIT_FAILED — n'est PAS
 * réutilisée, et c'est voulu. Panelys refuse une référence déjà traitée (code
 * 10001) ; une relance doit donc porter une référence neuve. La règle
 * ci-dessous fait les deux sans distinction de parcours : elle ne réutilise que
 * DRAFT et SENT.
 */
class FarmerPayoutLauncher
{
    private PanelysPushClient $client;

    public function __construct(PanelysPushClient $client)
    {
        $this->client = $client;
    }

    /**
     * Prépare l'opération (ou reprend celle restée sans réponse) et l'envoie.
     *
     * Ne décide RIEN du sort de l'achat : l'appelant lit l'état du versement et
     * en tire ses propres conclusions. C'est volontaire — l'achat et le
     * versement ont des cycles de vie différents, et les mélanger ici ferait de
     * ce service un deuxième endroit où se joue la règle métier.
     *
     * @param  array  $attributes  les colonnes de farmer_payouts, sans la référence
     * @return FarmerPayout        l'opération, enregistrée, avec son état à jour
     */
    public function envoyer(array $attributes): FarmerPayout
    {
        /**
         * ⚠️ UN ACHAT DÉJÀ PAYÉ NE REPART PAS CHEZ PANELYS.
         *
         * Dernière ligne de défense, et la seule qui couvre les DEUX portes
         * d'entrée : l'achat (/purchase/store) et la relance (/payment-retry).
         * Le contrôle de la relance porte sur la ligne paiement_failed ; ici il
         * porte sur ce qui fait foi — un dépôt déjà abouti pour le même achat.
         *
         * On rend l'opération existante au lieu de lever : l'appelant lit son
         * état, conclut « dépôt abouti », et marque l'achat payé exactement
         * comme la première fois. La relance devient donc idempotente — rejouable
         * sans risque, ce qui est tout son intérêt — plutôt que fautive.
         *
         * ⚠️ Ne concerne PAS la relance du seul volet Mobile Money après un
         * dépôt réussi : ce parcours (/farmer-payouts/{id}/retry) appelle
         * directement PanelysPushClient::retryPayout() et ne passe jamais ici.
         */
        $deja = $this->depotDejaAbouti($attributes);

        if ($deja) {
            return $deja;
        }

        $payout = $this->operationEnCours($attributes);

        if (! $payout) {
            $payout = new FarmerPayout($attributes);
            $payout->partner_reference = FarmerPayout::generatePartnerReference();
            $payout->state = FarmerPayout::STATE_DRAFT;
            $payout->save();
        }

        // ⚠️ SENT est posé AVANT l'appel réseau, et sauvegardé. Si la requête se
        // perd, l'opération reste retrouvable dans un état qui dit « envoyée,
        // sort inconnu » — la seule information qui permette de ne pas payer
        // deux fois au coup suivant.
        $payout->state = FarmerPayout::STATE_SENT;
        $payout->sent_at = $payout->sent_at ?: now();
        $payout->attempts = $payout->attempts + 1;
        $payout->save();

        $resultat = $this->client->depositWithMomoPayout($payout->toApiPayload());

        $payout->applyOperationResult($resultat);
        $payout->save();

        return $payout;
    }

    /**
     * L'opération, pour le MÊME achat, dont le dépôt a déjà abouti.
     *
     * Le rapprochement se fait ici sur l'achat (transaction_reason) et non sur
     * le montant : c'est précisément parce qu'un montant modifié entre deux
     * relances échappe au rapprochement de operationEnCours() qu'il faut une
     * clé stable à ce niveau. Sans transaction_reason, on ne peut rien affirmer
     * et on laisse passer — le verrou de la relance reste la protection de tête.
     */
    private function depotDejaAbouti(array $attributes): ?FarmerPayout
    {
        $achat = $attributes['transaction_reason'] ?? null;

        if (empty($achat)) {
            return null;
        }

        return FarmerPayout::where('transaction_reason', $achat)
            ->whereIn('state', [
                FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT,
                FarmerPayout::STATE_PAID,
                FarmerPayout::STATE_PARTIAL,
                FarmerPayout::STATE_PAYOUT_FAILED,
            ])
            ->orderByDesc('id')
            ->first();
    }

    /**
     * L'opération identique dont on ignore encore le sort, s'il y en a une.
     *
     * Le rapprochement se fait sur ce qui décrit l'opération aux yeux de
     * Panelys : qui paie, qui reçoit, et combien. Pas sur l'achat — un même
     * achat peut légitimement donner lieu à plusieurs tentatives.
     */
    private function operationEnCours(array $attributes): ?FarmerPayout
    {
        return FarmerPayout::whereIn('state', [FarmerPayout::STATE_DRAFT, FarmerPayout::STATE_SENT])
            ->where('delegue_id', $attributes['delegue_id'])
            ->where('matricule', $attributes['matricule'])
            ->where('deposit_amount', $attributes['deposit_amount'])
            ->where('payout_amount', $attributes['payout_amount'])
            ->where('receiver_reference', $attributes['receiver_reference'])
            ->first();
    }

    /**
     * Le dépôt a-t-il abouti ?
     *
     * ⚠️ C'EST LA QUESTION QUI DÉCIDE SI L'ACHAT EST PAYÉ. L'argent du
     * producteur est sécurisé sur son compte dès que le DÉPÔT passe ; le volet
     * Mobile Money suit ensuite sa propre machine d'états (règlement asynchrone,
     * relance possible). Un versement en échec après un dépôt réussi ne remet
     * donc pas l'achat en cause.
     */
    public static function depotAbouti(FarmerPayout $payout): bool
    {
        return in_array($payout->state, [
            FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT,
            FarmerPayout::STATE_PAID,
            FarmerPayout::STATE_PARTIAL,
            FarmerPayout::STATE_PAYOUT_FAILED,
        ], true);
    }
}
