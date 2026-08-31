<?php

namespace Tests\Support;

use App\Services\PanelysPushClient;

/**
 * ============================================================================
 *  UN FAUX PANELYS PUSH CLIENT — AUCUN FRANC NE BOUGE
 * ============================================================================
 *
 * La vraie classe appelle l'API partenaire de Panelys, qui déplace de l'ARGENT
 * RÉEL. Ce faux prend sa place et note ce qu'on lui a demandé.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CE FAUX-CI EN PLUS DE FakePush
 * ----------------------------------------------------------------------------
 *
 * ⚠️ IL Y A DEUX CLIENTS PUSH DANS CE PROJET, ET ILS NE SE REMPLACENT PAS.
 *
 *   Panelys\Push\Push            lié sous « push », utilisé par la façade
 *                                PanelysPush -> remplacé par FakePush
 *   App\Services\PanelysPushClient  résolu par son nom de CLASSE, utilisé par le
 *                                parcours « dépôt + versement Mobile Money »
 *                                -> remplacé par CE faux-ci
 *
 * Le second est arrivé avec le versement Mobile Money réel. Les tests d'achat
 * ne remplaçaient que le premier : le vrai client partait donc appeler la
 * passerelle pendant la suite, l'appel échouait, et huit tests d'achat Mobile
 * Money tombaient en 400 — sans que le message d'erreur ne dise jamais qu'un
 * appel réseau était en cause.
 *
 * ----------------------------------------------------------------------------
 *  LA FORME DU RÉSULTAT
 * ----------------------------------------------------------------------------
 *
 * On rend exactement ce que produit PanelysPushClient::normalize(), parce que
 * c'est ce que FarmerPayout::applyOperationResult() lit, clé par clé. Un faux
 * qui rendrait « ce qui suffit à faire passer le test » finirait par diverger de
 * la vraie enveloppe, et les tests deviendraient verts sur du code qui casse en
 * production.
 *
 * Le cas nominal reproduit le succès réel : dépôt SUCCESS et versement INITIATED
 * — « lancé, pas encore réglé », le règlement Mobile Money étant asynchrone.
 * FarmerPayout traduit cela en COMPLETED_PENDING_SETTLEMENT, et l'achat est payé.
 */
class FakePanelysPushClient extends PanelysPushClient
{
    /** @var array<int, array<string, mixed>> Les charges utiles reçues, dans l'ordre. */
    public array $calls = [];

    /**
     * Quand ce drapeau est levé, Panelys refuse le dépôt.
     *
     * Indispensable : l'achat se comporte très différemment selon que le dépôt
     * passe ou échoue (400 et pesée conservée, contre 200 et achat payé). Un
     * chemin qu'on ne sait pas déclencher est un chemin qu'on n'a jamais testé.
     */
    public bool $shouldFail = false;

    public function __construct()
    {
        // On n'appelle PAS le constructeur parent : il lit la configuration de la
        // passerelle (URL, identifiants) dont ce faux n'a aucun besoin, et qui
        // n'est pas renseignée en test.
    }

    /**
     * Reproduit le refus REEL observe en QA : le depot echoue, MAIS Panelys
     * renvoie quand meme une reference de transaction, et le versement est
     * saute.
     *
     * ⚠️ C'est cette forme-la qui a fait marquer un achat PAYE alors que le
     * producteur n'avait rien recu. Un faux qui rendrait « deposit => null »
     * sur echec — la variante shouldFail — ne reproduit PAS le piege : c'est
     * justement la PRESENCE de la reference qui trompait la machine a etats.
     */
    public bool $shouldFailWithReference = false;

    /** Le motif exact renvoye par Panelys en QA. */
    public const MOTIF_DU_REFUS = 'Le transfert producteur est momentanement indisponible';

    public function depositWithMomoPayout(array $payload): array
    {
        $this->calls[] = $payload;

        if ($this->shouldFailWithReference) {
            $refus = $this->enveloppe(
                false,
                ['status' => 'FAILED', 'code' => '900118', 'message' => self::MOTIF_DU_REFUS, 'transactionReference' => 'P.FAKE-REFUS', 'amount' => 14000],
                ['status' => 'SKIPPED', 'code' => '91107', 'message' => 'payout skipped because the deposit did not succeed', 'transactionReference' => null, 'amount' => 14000]
            );

            // Le code et le MOTIF réels : ce sont eux que l'application recopie
            // dans la ligne d'échec, et que quelqu'un lira pour comprendre.
            $refus['code'] = '900118';
            $refus['message'] = self::MOTIF_DU_REFUS;

            return $refus;
        }

        if ($this->shouldFail) {
            return $this->enveloppe(false, null, null);
        }

        return $this->enveloppe(
            true,
            ['status' => 'SUCCESS', 'transactionReference' => 'FAKE-DEPOT-' . (count($this->calls))],
            ['status' => 'INITIATED', 'transactionReference' => 'FAKE-PAYOUT-' . (count($this->calls)), 'retryable' => false]
        );
    }

    /** La dernière charge utile reçue, ou null si le client n'a jamais été appelé. */
    public function lastCall(): ?array
    {
        return empty($this->calls) ? null : $this->calls[count($this->calls) - 1];
    }

    /**
     * L'enveloppe normalisée, à l'identique de PanelysPushClient::normalize().
     *
     * Toutes les clés sont présentes, y compris celles laissées à null :
     * applyOperationResult() y accède sans isset() (« $result['network_error'] »),
     * une clé manquante y produirait donc une erreur, pas un comportement dégradé.
     */
    private function enveloppe(bool $succes, ?array $deposit, ?array $payout): array
    {
        $object = array_filter([
            'partnerReference' => 'FAKE-PARTNER-REF',
            'deposit' => $deposit,
            'payout' => $payout,
        ]);

        return [
            'network_error' => false,
            'http_status' => $succes ? 200 : 400,
            'success' => $succes,
            'code' => $succes ? '200' : '400',
            'message' => $succes ? 'Operation acceptee (faux client).' : 'Depot refuse (faux client).',
            'partner_reference' => 'FAKE-PARTNER-REF',
            'deposit' => $deposit,
            'payout' => $payout,
            'payout_status' => $payout['status'] ?? null,
            'retryable' => $payout['retryable'] ?? null,
            'object' => $object,
            'raw' => ['status' => $succes, 'object' => $object],
        ];
    }
}
