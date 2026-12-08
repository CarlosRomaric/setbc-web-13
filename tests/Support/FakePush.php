<?php

namespace Tests\Support;

use Panelys\Push\Push;

/**
 * ============================================================================
 *  UN FAUX PANELYS PUSH — AUCUN FRANC NE BOUGE
 * ============================================================================
 *
 * La vraie classe appelle l'API partenaire de Panelys, qui déplace de l'ARGENT
 * RÉEL. C'est, de très loin, la dernière chose qu'on veut voir se produire pendant
 * une suite de tests qui tourne cent fois par jour.
 *
 * Ce faux prend sa place et note ce qu'on lui a demandé. Le test peut ensuite
 * vérifier : « as-tu bien été appelé ? avec quel montant ? vers quel matricule ? »
 *
 * Injection :
 *
 *     $this->app->instance('push', new FakePush());
 *
 * PushServiceProvider enregistre la vraie classe sous le nom « push », et la façade
 * PanelysPush résout ce nom. Tout le code de production tombe donc ici sans le
 * savoir — y compris PurchaseController::store, qu'on n'a pas eu à modifier pour
 * le rendre testable.
 */
class FakePush extends Push
{
    /** @var array<int, array<string, mixed>> Les transferts demandés, dans l'ordre. */
    public array $transfers = [];

    /**
     * Quand ce drapeau est levé, Panelys refuse le transfert.
     *
     * C'est indispensable : store() se comporte très différemment selon que le
     * paiement passe ou échoue (statut PAYE contre IMPAYE, création d'un
     * PaiementFailed, SMS d'échec…). Un chemin qu'on ne sait pas déclencher est un
     * chemin qu'on n'a jamais testé.
     */
    public bool $shouldFail = false;

    /**
     * Quand ce drapeau est levé, Push ne répond pas (délai dépassé, coupure) :
     * l'ancienne classe renvoyait alors success = false SANS réponse exploitable
     * (data = null). On ne sait pas si le virement est parti.
     */
    public bool $noResponse = false;

    /**
     * Quand ce drapeau est levé, Push n'a pas répondu et la relecture n'a rien
     * tranché : la forme EXACTE de Push::resultat() pour un sort INCONNU.
     * L'achat ne doit alors ni être payé, ni être relançable.
     */
    public bool $shouldBeUnknown = false;

    public function transferByMatricule($amount, $posId, $senderNumber, $matricule, $reference, $metadata = null): array
    {
        $this->transfers[] = [
            'amount' => $amount,
            'posId' => $posId,
            'senderNumber' => $senderNumber,
            'matricule' => $matricule,
            'reference' => $reference,
            'metadata' => $metadata,
        ];

        if ($this->noResponse) {
            return [
                'success' => false,
                'message' => 'UV transfer to the farmer failed.',
                'data' => null,
            ];
        }

        if ($this->shouldBeUnknown) {
            return [
                'success' => false,
                'message' => 'UV transfer outcome unknown, verification pending.',
                'data' => ['msg' => \App\Models\PaiementFailed::MOTIF_VERIFICATION, 'code' => null, 'transactionId' => null],
                'outcome' => 'UNKNOWN',
                'verified' => true,
            ];
        }

        if ($this->shouldFail) {
            // On reproduit la forme EXACTE que renvoie la vraie classe en cas de
            // refus : store() lit « $result['data']['msg'] » pour renseigner le motif
            // dans PaiementFailed. Un faux qui répondrait autre chose ferait passer
            // le test sur un comportement qui n'existe pas.
            return [
                'success' => false,
                'message' => 'UV transfer to the farmer failed.',
                'data' => ['msg' => 'Solde insuffisant'],
                'outcome' => 'FAILED',
                'verified' => false,
            ];
        }

        return [
            'success' => true,
            'message' => 'UV transfer to the farmer has been successfully completed.',
            // C'est Panelys qui attribue la référence définitive de la transaction,
            // et store() remplace la sienne par celle-ci. On le reproduit.
            'data' => ['transactionId' => 'TX-' . $reference, 'code' => '00'],
            'outcome' => 'PAID',
            'verified' => false,
        ];
    }

    public function transfer($amount, $posId, $senderNumber, $receiverNumber): array
    {
        return [
            'success' => ! $this->shouldFail,
            'message' => 'fake',
            'data' => ['transactionId' => 'TX-FAKE', 'code' => '00'],
        ];
    }

    public function balanceByUsername($username): array
    {
        return ['success' => true, 'data' => ['balance' => 1000000]];
    }
}
