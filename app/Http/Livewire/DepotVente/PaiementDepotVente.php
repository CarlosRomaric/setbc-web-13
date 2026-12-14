<?php

namespace App\Http\Livewire\DepotVente;

use App\Models\Depotvente;
use App\Models\Purchase;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Panelys\Push\Facades\Push as PanelysPush;
use Illuminate\Support\Facades\DB;
use App\Services\Push\PushPaymentSwitch;
use Exception;
use Log;
use Carbon\Carbon;

class PaiementDepotVente extends ModalComponent
{
    use LivewireAlert;

    /** Plafond carte d'un producteur kyc 1 (FCFA). */
    public const MAX_CARD_AMOUNT_KYC_1 = 4000000;

    /** Plafond carte d'un producteur kyc 0 / null (FCFA). */
    public const MAX_CARD_AMOUNT_KYC_0 = 200000;

    public $depotvente;
    public $soldeAgribusiness;
    public $cardAmount = 0;  // Initialisation explicite
    public $cashAmount = 0;  // Initialisation explicite
    public $amountTotal = 0; // Assure-toi que c'est bien défini avant le rendu
    public $amountMaxCard = self::MAX_CARD_AMOUNT_KYC_1; // Valeur par défaut
    public $amountMinCard;
    public $posId;
    public $result;
    public $step = 1;

    // Montants figés après validation dans save(). denied() s'appuie
    // uniquement sur ces valeurs pour ne PAS dépendre de la valeur de
    // l'input re-synchronisée (qui peut être corrompue par le cycle
    // Alpine/Livewire entre save() et denied()).
    public $confirmedCardAmount = null;
    public $confirmedCashAmount = null;

    // Vrai pendant l'affichage de la popup de confirmation : le formulaire est
    // alors flouté et non-interactif, jusqu'à confirmation / annulation / échec.
    public $awaitingConfirmation = false;

    public function rules()
    {
        return [
            "cashAmount" => [
                "required_if:step,3"
            ],
            "cardAmount" => [

                function ($attribute, $value, $fail) {
                    $value = (int) $this->cleanAmount($value);
                    $amountMinCard =  (int) $this->cleanAmount($this->amountMinCard);
                    // Plafond recalculé côté serveur : $amountMaxCard est une
                    // propriété publique, donc modifiable depuis le navigateur.
                    $amountMaxCard =  $this->resolveMaxCardAmount();
                    $amountTotal =  (int) $this->cleanAmount($this->amountTotal);

                    // Le tout-espèces dépend du kyc en base, jamais de $step
                    // (propriété publique, modifiable depuis le navigateur).
                    if ($this->isCashOnly()) {
                        $this->cardAmount = 0; // Fixe la valeur à 0
                        return;
                    }

                    // Minimum requis sur la carte (kyc 0/null → 20 000, sinon 20 %).
                    if ($value < $amountMinCard) {
                        return $fail('Attention, vous devez régler au moins ' . format_amount($amountMinCard) . ' FCFA  sur la carte du producteur. Modifiez le montant à régler sur la carte.');
                    }


                    if ($value > ($amountMaxCard)) {

                        return $fail('Attention, le montant maximum autorisé sur cette carte est de ' . format_amount($amountMaxCard) . ' FCFA. Merci d\'ajuster votre paiement en conséquence et régler la différence en espèces.  ');
                    }

                    if ($value > $amountTotal) {
                        return $fail('Attention, le montant   de ' . format_amount($value) . ' saisit est supérieur au montant total de cette vente  qui est de ' . format_amount($amountTotal));
                    }
                }
            ],
        ];
    }

    public function messages()
    {
        return [
            'cashAmount.required' => 'Le montant à régler en espèce est obligatoire',
            'cardAmount.required' => 'Veuillez saisir le montant à régler sur la carte du producteur',
        ];
    }

    /**
     * Normalise un montant formaté en un entier FCFA propre.
     *
     * Retire tout séparateur de milliers (espaces normaux/insécables/fins,
     * apostrophes, virgules…) en ne gardant que les chiffres et le point
     * décimal, puis tronque l'éventuelle partie décimale (les montants sont
     * manipulés en FCFA entiers, comme l'affichage via format_amount).
     *
     * Évite à la fois la troncature au cast (int) quand un séparateur subsiste
     * (ex. (int)"200 000" === 200) ET la corruption des montants décimaux
     * (560000.50 ne doit pas devenir 5600005).
     *
     * @param  mixed  $value
     * @return string
     */
    private function cleanAmount($value)
    {
        $digits = preg_replace('/[^\d.]/', '', (string) $value);
        return (string) (int) $digits;
    }

    /**
     * Montant minimum à régler sur la carte, selon le kyc du producteur.
     *
     *  - kyc 0 (y compris null/vide, assimilés à 0 → carte limitée à 200 000) :
     *    minimum FIXE de 20 000 FCFA, plafonné au total pour ne jamais dépasser
     *    le coût de la vente.
     *  - autres kyc : 20 % du total.
     */
    private function resolveMinCardAmount(): int
    {
        $total = (int) $this->cleanAmount($this->amountTotal);

        if ((int) $this->depotvente->farmer->kyc === 0) {
            return (int) min(20000, $total);
        }

        return (int) round($total * 0.2);
    }

    /**
     * Plafond carte selon le kyc du producteur, lu en base et jamais dans une
     * propriété publique : '1' → 4 000 000, '0' / null / '' → 200 000,
     * '-1' et toute autre valeur → 0 (pas de paiement carte).
     */
    private function resolveMaxCardAmount(): int
    {
        $kyc = $this->depotvente->farmer->kyc;

        if ($kyc === '1' || $kyc === 1) {
            return self::MAX_CARD_AMOUNT_KYC_1;
        }

        if ($kyc === null || $kyc === '' || $kyc === '0' || $kyc === 0) {
            return self::MAX_CARD_AMOUNT_KYC_0;
        }

        return 0;
    }

    /** Carte non activée (kyc '-1') : le producteur est réglé tout en espèces. */
    private function isCashOnly(): bool
    {
        return (string) $this->depotvente->farmer->kyc === '-1';
    }

    /** Montant total de la vente, relu en base (somme des sacs). */
    private function freshTotalAmount(): int
    {
        return (int) $this->depotvente->purchase->purchaseItems()->sum('amount');
    }

    public function mount(Depotvente $depotvente)
    {
        // Seule la coopérative du dépôt-vente peut le régler : le paiement part
        // de SON compte Push (pos_id de l'utilisateur connecté).
        abort_unless(
            (string) $depotvente->agribusiness_id === (string) auth()->user()->agribusiness_id,
            403
        );

        $this->depotvente = $depotvente;
        $this->amountTotal = $this->depotvente->purchase->purchaseItems->sum('amount');
        $this->cardAmount = $this->amountTotal;

        // Minimum carte selon le kyc (kyc 0 / null → 20 000, sinon 20 %).
        $this->amountMinCard = $this->resolveMinCardAmount();
        $this->amountMaxCard = self::MAX_CARD_AMOUNT_KYC_1;
        $this->posId = auth()->user()->agribusiness->pos_id;
    }

    public function getListeners()
    {
        return [
            'denied',
            'cancelled',
        ];
    }

    public function agribusinessSolde()
    {
        $users = auth()->user();
        $token = $users->getToken();

        if ($token == false) {
            return 'Solde indisponible';
        }

        $object_solde = $users->getSolde($token);

        if (!is_null($object_solde) && is_array($object_solde->object)) {
            foreach ($object_solde->object as $data) {
                if ($data->isManager) {
                    return format_amount($data->balance);
                }
            }
        }
    }

    /**
     * Paiements Push coupés depuis le portail développeur : le règlement d'un
     * dépôt-vente est refusé, sans rien écrire dans paiement_failed (il n'y a
     * pas de paiement en échec, seulement une opération refusée).
     */
    private function refuserSiPaiementsPushCoupes(): bool
    {
        if (PushPaymentSwitch::isEnabled()) {
            return false;
        }

        $this->awaitingConfirmation = false;
        $this->alert('error', PushPaymentSwitch::MESSAGE . ' Le règlement des dépôts-ventes est indisponible.', [
            'position' => 'center',
            'timer'    => 10000,
        ]);

        return true;
    }

    public function denied()
    {
        // La confirmation est levée : le formulaire redevient actif (le spinner
        // de chargement prend le relais pendant le virement).
        $this->awaitingConfirmation = false;

        // Revérifié ici et pas seulement dans save() : l'interrupteur a pu être
        // coupé pendant que la confirmation était affichée.
        if ($this->refuserSiPaiementsPushCoupes()) {
            return;
        }

        // Sécurité : denied() ne doit jamais s'exécuter sans des montants
        // validés au préalable par save().
        if (is_null($this->confirmedCardAmount)) {
            $this->alert('error', 'Veuillez ressaisir puis valider le montant avant de confirmer.', [
                'position' => 'center',
                'timer'    => 6000,
            ]);
            return;
        }

        // Toutes les propriétés publiques peuvent être modifiées depuis le
        // navigateur : le total, le minimum, le plafond, l'espèce et le solde
        // sont donc RECALCULÉS ici, et le montant carte figé est revérifié.
        $cardAmount    = $this->isCashOnly() ? 0 : (int) $this->confirmedCardAmount;
        $amountTotal   = $this->freshTotalAmount();
        $this->amountTotal = $amountTotal;
        $amountMinCard = $this->resolveMinCardAmount();
        $amountMaxCard = $this->resolveMaxCardAmount();
        $cashAmount    = max($amountTotal - $cardAmount, 0);
        $solde         = (int) $this->cleanAmount($this->agribusinessSolde());

        if ($cardAmount < 0 || $cardAmount > $amountMaxCard) {
            $this->alert('error', 'Le montant sur carte dépasse le plafond autorisé de ' . format_amount($amountMaxCard) . ' FCFA. Le paiement a été annulé.', [
                'position' => 'center',
                'timer'    => 10000,
            ]);
            return;
        }

        if (! $this->isCashOnly() && $cardAmount < $amountMinCard) {
            $this->alert('error', 'Le montant sur carte (' . format_amount($cardAmount) . ' FCFA) est inférieur au minimum requis (' . format_amount($amountMinCard) . ' FCFA). Le paiement a été annulé.', [
                'position' => 'center',
                'timer'    => 10000,
            ]);
            return;
        }

        if ($cardAmount > $amountTotal) {
            $this->alert('error', 'Le montant sur carte dépasse le montant total de la vente. Le paiement a été annulé.', [
                'position' => 'center',
                'timer'    => 8000,
            ]);
            return;
        }

        Log::info("amount_carte: " . $cardAmount);
        Log::info("solde Cooperative: " . $solde);

        if (!($solde > 0 && $solde >= $cardAmount)) {
            $this->alert('warning', "Le solde de votre coopérative est inférieur au montant à régler, veuillez recharger votre compte.");
            return;
        }

        // Un seul virement par dépôt-vente, même sur double clic, rejeu réseau
        // ou deux onglets : la ligne est verrouillée et son statut relu en base
        // avant d'appeler Push. Un second appel attend le verrou, puis voit
        // status = 1 et s'arrête.
        $issue = DB::transaction(function () use ($cardAmount, $cashAmount) {
            $depot = Depotvente::whereKey($this->depotvente->getKey())->lockForUpdate()->first();

            if (is_null($depot) || (string) $depot->status === '1') {
                return 'deja_paye';
            }

            // Un virement précédent a un résultat inconnu : seul le support,
            // après vérification chez Push, peut débloquer le dépôt-vente.
            if (! is_null($depot->push_incertain_at)) {
                return 'incertain_existant';
            }

            $purchase = Purchase::find($depot->purchase_id);

            // L'achat peut avoir été réglé par un autre chemin (API, correction)
            // sans que le dépôt-vente soit soldé : on ne paie pas deux fois.
            if ($purchase->status === 'PAYE') {
                return 'deja_paye';
            }

            $this->result = PanelysPush::transferByMatricule($cardAmount, $this->posId, '225' . $this->depotvente->agribusiness->phone, $this->depotvente->farmer->identifier, $purchase->reference);

            Log::info(json_encode($this->result));

            if (empty($this->result['success'])) {
                // Refus franc et motivé par Push (outcome FAILED, data = sa réponse) :
                // l'argent n'est pas parti. Sort INCONNU (outcome UNKNOWN : pas de
                // réponse exploitable, ou relecture chez Push restée indécise) :
                // le virement a PU partir → on bloque toute relance.
                if (! \App\Services\Push\DepositOutcomeResolver::estInconnu($this->result) && is_array($this->result['data'] ?? null)) {
                    return 'refuse';
                }

                $depot->push_incertain_at = Carbon::now();
                $depot->save();

                Log::critical('Dépôt-vente : virement Push au résultat inconnu, paiement bloqué', [
                    'depotvente_id' => $depot->getKey(),
                    'purchase_id'   => $purchase->getKey(),
                    'reference'     => $purchase->reference,
                    'amount_push'   => $cardAmount,
                    'push'          => $this->result,
                ]);

                return 'incertain';
            }

            // Trace avant écriture : si l'enregistrement échouait, le virement
            // Push resterait retrouvable par sa référence.
            Log::warning('Dépôt-vente payé par Push', [
                'depotvente_id'  => $depot->getKey(),
                'purchase_id'    => $purchase->getKey(),
                'amount_push'    => $cardAmount,
                'transaction_id' => $this->result['data']['transactionId'] ?? null,
            ]);

            $depot->status = 1;
            $depot->save();

            $purchase->amount_push = $cardAmount;
            $purchase->cash_amount = $cashAmount;
            $purchase->status = "PAYE";
            $purchase->reference = $this->result['data']['transactionId'];
            // Portable MySQL / SQL Server (l'ancien format 'Ymd H:0:0' était refusé par MySQL).
            $purchase->date_paiement = Carbon::now()->startOfHour();
            $purchase->save();

            return 'paye';
        });

        if ($issue === 'deja_paye') {
            $this->alert('info', 'Ce dépôt-vente est déjà réglé. Aucun nouveau paiement n\'a été effectué.', ['timer' => 8000]);
            $this->closeModal();
            $this->emit('refreshList');
            return;
        }

        if ($issue === 'incertain' || $issue === 'incertain_existant') {
            $this->alert('error', "Le résultat du virement vers la carte du producteur est inconnu (pas de réponse de Push). Ne relancez pas le paiement : contactez le support, qui vérifiera si l'argent est arrivé.", [
                'position' => 'center',
                'timer'    => 15000,
            ]);
            return;
        }

        if ($issue === 'refuse') {
            $motif = $this->result['data']['msg'] ?? null;
            $this->alert('warning', 'Le virement a été refusé par Push' . ($motif ? ' : ' . $motif : '') . '. Aucun montant n\'a été débité. Veuillez contacter le support pour assistance.', ['timer' => 10000]);
            return;
        }

        $this->depotvente->status = 1;
        $this->confirmedCardAmount = null;
        $this->confirmedCashAmount = null;
        $this->alert('success', 'Rechargement effectué avec succès');
        $this->closeModal();
        $this->emit('refreshList');
    }

    public function cancelled()
    {
        // Confirmation annulée : on déverrouille le formulaire pour permettre
        // à l'utilisateur d'agir à nouveau.
        $this->awaitingConfirmation = false;
    }

    public function setStep($newStep)
    {
        $this->step = $newStep;
    }



    public function paiementTotal()
    {
        $this->setStep($this->determineStep());
        $this->cardAmount = $this->amountTotal; // Paiement total → tout sur la carte
        $this->cashAmount = 0; // Pas d'espèces

    }

    public function paiementMixte()
    {
        $this->setStep($this->determineStep(3));
        // Si KYC permet un paiement partiel par carte


        $this->cardAmount = $this->amountTotal;
        $this->cashAmount = 0;

    }

    private function determineStep($defaultStep = 2)
    {
        $kyc = $this->depotvente->farmer->kyc ?? null;

        // kyc null/vide est assimilé à kyc 0 → carte limitée à 200 000 FCFA.
        $limits = [
            '-1' => null,
            '0'  => self::MAX_CARD_AMOUNT_KYC_0,
            '1'  => self::MAX_CARD_AMOUNT_KYC_1,
            null => self::MAX_CARD_AMOUNT_KYC_0,
        ];

        $messages = [
            '-1' => "Attention! La carte du producteur n'est pas activée. Veuillez régler ce producteur en espèces",
            '0'  => 'La carte du producteur est limitée à ' . format_amount($limits['0']) . ' FCFA.',
            '1'  => 'La carte du producteur est limitée à ' . format_amount($limits['1']) . ' FCFA.',
            null => 'La carte du producteur est limitée à ' . format_amount($limits[null]) . ' FCFA.',
        ];

        if (isset($messages[$kyc])) {
            $this->alert('warning', $messages[$kyc], ['timer' => 10000]);
        }

        $this->amountMaxCard = $limits[$kyc] ?? null;

        if ($kyc == "-1") {
            // **Cas KYC interdit → Tout en cash**
            $this->cashAmount = $this->amountTotal; // Assurez-vous qu'il est bien défini
            $this->cardAmount = $this->amountTotal;

            return 4;
        }
        return $defaultStep;
    }

    public function prevStep()
    {
        $this->step = 1;
    }


    public function save()
    {
        if ($this->refuserSiPaiementsPushCoupes()) {
            return;
        }

        if (is_null($this->cashAmount)) {
            $this->cashAmount = 0;
        }

        $this->validate();

        $amountTotal = (int) $this->cleanAmount($this->amountTotal);

        // En paiement cash (step 4), tout est en espèces.
        $cardAmount = $this->isCashOnly() ? 0 : (int) $this->cleanAmount($this->cardAmount);

        if ($cardAmount > $amountTotal) {
            $this->alert('error', 'Le montant sur carte dépasse le montant total de la vente. Veuillez corriger le montant.', [
                'position' => 'center',
                'timer'    => 8000,
            ]);
            return;
        }

        // L'espèce est TOUJOURS déduite du total : on ne dépend plus d'une
        // valeur cashAmount synchronisée séparément (source d'incohérences
        // lors des allers-retours Livewire effacer/ressaisir).
        $cashAmount = max($amountTotal - $cardAmount, 0);

        // Fige les montants validés : denied() ne lira que ceux-ci.
        $this->confirmedCardAmount = $cardAmount;
        $this->confirmedCashAmount = $cashAmount;

        // Floute et verrouille le formulaire pendant la confirmation.
        $this->awaitingConfirmation = true;

        $this->alert('warning', 'Confirmer le paiement', [
            'showDenyButton'   => true,
            'denyButtonText'   => 'Confirmer',
            'showCancelButton' => true,
            'cancelButtonText' => 'Annuler',
            'onDenied'         => 'denied',
            'onDismissed'      => 'cancelled',
            'timer'            => 30000,
        ]);

        sleep(1);
        $this->emit('refreshList');
    }

    public function render()
    {
        $this->amountTotal = $this->depotvente->purchase->purchaseItems->reduce(function ($total, $item) {
            return $total + $item->amount;
        });

        // Garde le minimum carte synchronisé avec le total et le kyc.
        $this->amountMinCard = $this->resolveMinCardAmount();

        $this->soldeAgribusiness = $this->agribusinessSolde();

        $cardAmount = (int) $this->cleanAmount($this->cardAmount);
        $amountMinCard = (int) $this->amountMinCard;
        $soldeInsuffisant = is_numeric($this->cleanAmount($this->soldeAgribusiness))
            ? (int) $this->cleanAmount($this->soldeAgribusiness) <= 0
            : false;
        // Le minimum (kyc 0/null → 20 000, sinon 20 %) est déjà dans amountMinCard.
        $cardBelowMin = $this->step === 3 && $cardAmount < $amountMinCard;

        $data = [
            'soldeAgribusiness'   => $this->soldeAgribusiness,
            'isValidateDisabled'  => $soldeInsuffisant || $cardBelowMin,
            'soldeInsuffisant'    => $soldeInsuffisant,
            'cardBelowMin'        => $cardBelowMin,
            'pushPaymentsDisabled' => PushPaymentSwitch::isDisabled(),
        ];
        return view('livewire.depot-vente.paiement-depot-vente', $data);
    }
}
