<?php

namespace Tests\Unit\MobileMoney;

use App\Models\FarmerPayout;
use Tests\TestCase;

/**
 * ============================================================================
 *  ⚠️ UN DÉPÔT REFUSÉ NE DOIT JAMAIS PASSER POUR UN DÉPÔT RÉUSSI
 * ============================================================================
 *
 * Constaté en QA : un achat Mobile Money a été enregistré « PAYE », avec une
 * date de paiement, alors que Panelys avait REFUSÉ le dépôt (« Le transfert
 * producteur est momentanément indisponible ») et sauté le versement. Le
 * producteur n'a rien reçu, et l'application affirme le contraire.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI PERSONNE NE L'A VU VENIR
 * ----------------------------------------------------------------------------
 *
 * applyOperationResult() tenait le dépôt pour abouti dès qu'une référence de
 * transaction existait :
 *
 *     $depositSucceeded = ... || !empty($this->deposit_reference) || ...
 *
 * Or ⚠️ PANELYS RENVOIE UNE « transactionReference » MÊME SUR UN DÉPÔT
 * « FAILED ». La présence d'une référence ne prouve donc rien : elle dit qu'une
 * transaction a été ENREGISTRÉE, pas qu'elle a ABOUTI.
 *
 * L'enchaînement complet :
 *   dépôt FAILED, mais référence présente
 *     -> depositSucceeded = true
 *     -> état PAYOUT_FAILED (au lieu de DEPOSIT_FAILED)
 *     -> PurchaseController compte PAYOUT_FAILED parmi les états « dépôt OK »
 *     -> l'achat est marqué PAYE et l'API répond 200.
 *
 * Chaque maillon se défend seul ; c'est leur enchaînement qui ment.
 *
 * ----------------------------------------------------------------------------
 *  LA RÈGLE POSÉE ICI
 * ----------------------------------------------------------------------------
 *
 * Un « status » explicitement FAILED sur le volet dépôt l'emporte sur tout le
 * reste. La déduction par la référence garde sa raison d'être — au retry, le
 * dépôt a réussi lors d'un appel précédent et la réponse ne le rappelle pas —
 * mais elle ne s'applique plus quand Panelys dit noir sur blanc que le dépôt a
 * échoué.
 */
class FarmerPayoutDepositFailedTest extends TestCase
{
    /** La réponse de QA, reprise clé pour clé. */
    private function reponseDeQa(): array
    {
        return [
            'network_error' => false,
            'http_status' => 200,
            'success' => false,
            'code' => '900118',
            'message' => 'Le transfert producteur est momentanement indisponible',
            'partner_reference' => '01M1BPP9A22YHR7SHXVC3WZ88V',
            'deposit' => [
                'status' => 'FAILED',
                'code' => '900118',
                'message' => 'Le transfert producteur est momentanement indisponible',
                // ⚠️ Présente malgré l'échec : c'est tout le piège.
                'transactionReference' => 'P.875331788173036',
                'amount' => 14000,
            ],
            'payout' => [
                'status' => 'SKIPPED',
                'code' => '91107',
                'message' => 'payout skipped because the deposit did not succeed',
                'transactionReference' => null,
                'amount' => 14000,
            ],
            'payout_status' => null,
            'retryable' => null,
            'object' => [],
            'raw' => [],
        ];
    }

    /** ⚠️ LE TEST QUI COMPTE : l'état doit dire que le DÉPÔT a échoué. */
    public function test_un_depot_refuse_avec_reference_reste_un_depot_echoue(): void
    {
        $payout = new FarmerPayout();
        $payout->state = FarmerPayout::STATE_SENT;

        $payout->applyOperationResult($this->reponseDeQa());

        $this->assertSame(FarmerPayout::STATE_DEPOSIT_FAILED, $payout->state);
    }

    /**
     * Et l'achat ne doit pas être considéré comme payé.
     *
     * On reproduit ici la liste d'états que PurchaseController tient pour
     * « dépôt abouti ». C'est le seul endroit qui relie la machine à états à sa
     * conséquence métier : de l'argent réputé versé.
     */
    public function test_un_depot_refuse_n_autorise_pas_a_marquer_l_achat_paye(): void
    {
        $payout = new FarmerPayout();
        $payout->state = FarmerPayout::STATE_SENT;

        $payout->applyOperationResult($this->reponseDeQa());

        $etatsQuiValentDepotAbouti = [
            FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT,
            FarmerPayout::STATE_PAID,
            FarmerPayout::STATE_PARTIAL,
            FarmerPayout::STATE_PAYOUT_FAILED,
        ];

        $this->assertNotContains(
            $payout->state,
            $etatsQuiValentDepotAbouti,
            "Un depot refuse par Panelys ferait marquer l'achat PAYE."
        );
    }

    /** La référence du dépôt reste conservée : elle sert au rapprochement. */
    public function test_la_reference_du_depot_est_conservee_pour_le_rapprochement(): void
    {
        $payout = new FarmerPayout();
        $payout->state = FarmerPayout::STATE_SENT;

        $payout->applyOperationResult($this->reponseDeQa());

        $this->assertSame('P.875331788173036', $payout->deposit_reference);
    }

    /**
     * ⚠️ LE CAS QUE LA CORRECTION NE DOIT PAS CASSER : le retry.
     *
     * Lors d'un « momo-payout/retry », le dépôt a réussi à un appel PRÉCÉDENT et
     * la réponse ne contient aucun volet dépôt. C'est là que la déduction par la
     * référence garde son sens — sans elle, un retry ferait régresser
     * l'opération en DEPOSIT_FAILED alors que l'argent est bien déposé.
     */
    public function test_un_retry_sans_volet_depot_ne_regresse_pas(): void
    {
        $payout = new FarmerPayout();
        $payout->state = FarmerPayout::STATE_PARTIAL;
        $payout->deposit_reference = 'P.DEJA-DEPOSE';

        $payout->applyOperationResult([
            'network_error' => false,
            'http_status' => 200,
            'success' => false,
            'code' => '91190',
            'message' => 'Transfert Mobile Money refuse',
            'partner_reference' => '01M1BPP9A22YHR7SHXVC3WZ88V',
            'deposit' => null,
            'payout' => ['status' => 'FAILED', 'retryable' => false, 'transactionReference' => null],
            'payout_status' => null,
            'retryable' => null,
            'object' => [],
            'raw' => [],
        ]);

        $this->assertSame(FarmerPayout::STATE_PAYOUT_FAILED, $payout->state);
    }

    /** Le cas nominal n'est pas affecté : dépôt SUCCESS et versement lancé. */
    public function test_le_cas_nominal_reste_intact(): void
    {
        $payout = new FarmerPayout();
        $payout->state = FarmerPayout::STATE_SENT;

        $payout->applyOperationResult([
            'network_error' => false,
            'http_status' => 200,
            'success' => true,
            'code' => '00',
            'message' => 'OK',
            'partner_reference' => '01M1BPP9A22YHR7SHXVC3WZ88V',
            'deposit' => ['status' => 'SUCCESS', 'transactionReference' => 'P.OK'],
            'payout' => ['status' => 'INITIATED', 'transactionReference' => 'M.OK', 'retryable' => false],
            'payout_status' => null,
            'retryable' => null,
            'object' => [],
            'raw' => [],
        ]);

        $this->assertSame(FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT, $payout->state);
    }
}
