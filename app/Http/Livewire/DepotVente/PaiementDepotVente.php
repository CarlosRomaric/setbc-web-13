<?php

namespace App\Http\Livewire\DepotVente;

use App\Models\Depotvente;
use App\Models\Purchase;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Panelys\Push\Facades\Push as PanelysPush;
use Exception;
use Log;
use Symfony\Polyfill\Intl\Idn\Info;

class PaiementDepotVente extends ModalComponent
{
    use LivewireAlert;

    public $depotvente;
    public $amount_carte;
    public $soldeAgribusiness;
    public $amountTotal, $cashAmount, $cardAmount, $percentMinCash, $amountMinCard, $amountMaxCard, $visibleAmountCard;
    public $year;
    public $user;
    public $posId;
    public $result;
    public $visibleAmountToEnter = 0;
    public $errorReason;
    public $step = 1;

    public function rules()
    {
        return [
            "cashAmount" => [
                "required_if:step,3"
            ],
            "cardAmount" => [
                "required",
                function ($attribute, $value, $fail) {
                    $value = str_replace(' ', '', $value);

                    if ($value < ($this->amountMinCard)) {
                        return $fail('Attention, vous devez régler au moins ' . format_amount($this->amountMinCard) . ' FCFA  sur la carte du producteur. Modifiez le montant à régler sur la carte.');
                    }

                    if ($value > ($this->amountMaxCard)) {
                        return $fail('Le montant saisit est supérieur au montant à régler');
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

    public function mount(Depotvente $depotvente)
    {
        $this->depotvente = $depotvente;
        $this->amount_carte = 0;
        $this->cardAmount = format_amount($this->depotvente->purchase->purchaseItems->reduce(function ($total, $item) {
            return $total + $item->amount;
        }));


        $this->amountTotal = $this->depotvente->purchase->purchaseItems->reduce(function ($total, $item) {
            return $total + $item->amount;
        });



        $this->amountMinCard = $this->amountTotal * 0.5;
        $this->amountMaxCard = 2000000;
        $this->posId = auth()->user()->agribusiness->pos_id;
    }

    public function getListeners()
    {
        return [
            'denied',
            'dismissed',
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

    public function denied()
    {
        $this->cardAmount = str_replace(' ', '', $this->cardAmount);
        $this->amount_carte = str_replace(' ', '', $this->cardAmount);
        $this->soldeAgribusiness = str_replace(' ', '', $this->soldeAgribusiness);

        Log::info("amount_carteeee: " . $this->cardAmount);
        Log::info("solde Cooperative: " . $this->soldeAgribusiness);

        if ($this->soldeAgribusiness > 0 && $this->soldeAgribusiness > $this->amount_carte) {
            $purchase = Purchase::find($this->depotvente->purchase_id);

            $this->result = PanelysPush::transferByMatricule($this->amount_carte, $this->posId, '225' . $this->depotvente->agribusiness->phone, $this->depotvente->farmer->identifier, $purchase->reference);

            Log::info(json_encode($this->result));
            if (isset($this->result['success'])) {
                if ($this->result['success'] == true) {
                    $this->depotvente->status = 1;
                    $this->depotvente->save();
                    $purchase = Purchase::find($this->depotvente->purchase_id);
                    $purchase->amount_push = str_replace(' ', '', $this->cardAmount);
                    $purchase->cash_amount = str_replace(' ', '', $this->cashAmount);
                    $purchase->status = "PAYE";

                    $purchase->save();
                    $this->alert('success', 'Rechargement effectué avec succès');
                    $this->closeModal();
                    $this->emit('refreshList');
                } else {
                    $this->alert('warning', "Une erreur s'est produite, merci de contacter le support technique");
                }
            } else {
                $this->alert('warning', "Une erreur s'est produite, merci de contacter le support technique");
            }
        } else {
            $this->alert('warning', "Le solde de votre coopérative est inférieur au montant à régler, veuillez recharger votre compte.");
        }
    }


    /*
    public function denied()
    {
        // Nettoyage des valeurs (suppression des espaces inutiles)
        $this->cardAmount = (int) str_replace(' ', '', $this->cardAmount);
        $this->amount_carte = $this->cardAmount;
        //$this->soldeAgribusiness = (int) str_replace(' ', '', $this->soldeAgribusiness);
        $this->soldeAgribusiness = 500000;

        Log::info("Montant total: " . $this->cardAmount);
        Log::info("Solde Coopérative: " . $this->soldeAgribusiness);

        // Vérification du solde disponible
        if ($this->soldeAgribusiness <= 0 || $this->soldeAgribusiness < $this->amount_carte) {
            $this->alert('warning', "Le solde de votre coopérative est insuffisant. Veuillez recharger votre compte.");
            return;
        }

        // Récupération du KYC du producteur
        $kyc = $this->depotvente->farmer->kyc ?? null;

        $this->alert('warning', "le kyc du producteur est " . $kyc);

        // Définition de la limite de paiement par carte selon le KYC
        $limiteCarte = match ($kyc) {
            -1 => 0,         // KYC interdit → tout en cash
            0 => 200000,     // KYC basique → limite 200 000
            1, null => 2000000, // KYC validé ou non défini → limite 2 000 000
            default => 0     // Sécurité en cas de valeur inconnue
        };

        Log::info("KYC du Producteur: " . ($kyc ?? "Non défini"));
        Log::info("Limite Carte: " . $limiteCarte);

        // Détermination du mode de paiement
        if ($kyc == "-1") {
            0 => 200000,     // Basic KYC → limit 200,000
            1, null => 2000000, // Validated or undefined KYC → limit 2,000,000
            default => 0     // Safety in case of unknown value
            // **Cas 1 : KYC interdit → Tout en cash**
            $this->step = 4;
            $this->cardAmount = 0;
            $this->cashAmount = $this->amountTotal;

            $this->alert('error', "La carte du producteur n 'est pas activée. Le paiement sera effectué en espèces.");
        } elseif ($this->amount_carte <= $limiteCarte) {
            // **Cas 2 & 4 : Montant total ≤ limite KYC → Paiement total par carte**
            $this->step = 2;
        // Determine the payment method based on KYC and amount
            $this->cardAmount = $this->amount_carte;
            $this->cashAmount = 0;
            // Case 1: KYC prohibited → All in cash
            $this->alert('info', "Le paiement total par carte a été sélectionné.");
        } else {
            // **Cas 3 & 5 : Montant total > limite KYC → Paiement mixte**
            $this->step = 3;
            $this->cardAmount = $limiteCarte;
            $this->cashAmount = $this->amount_carte - $limiteCarte;
            $this->alert('info', "Le paiement mixte a été sélectionné. Montant carte : {$this->cardAmount}, Montant cash : {$this->cashAmount}");
            // Case 2 & 4: Total amount ≤ KYC limit → Total card payment
        }

        // Exécution du paiement
        $purchase = Purchase::find($this->depotvente->purchase_id);
        $this->result = PanelysPush::transferByMatricule(
            $this->cardAmount, // Montant à recharger sur la carte
            // Case 3 & 5: Total amount > KYC limit → Mixed payment
            $this->posId,
            '225' . $this->depotvente->agribusiness->phone,
            $this->depotvente->farmer->identifier,
            $purchase->reference
        );


        // Execute the payment

        Log::info("Résultat du paiement : " . json_encode($this->result));

            $this->cardAmount, // Amount to recharge on the card
        if (!empty($this->result['success']) && $this->result['success'] === true) {
            // Mise à jour des statuts
            $this->depotvente->status = 1;
            $this->depotvente->save();

            $purchase->amount_push = $this->cardAmount;
            $purchase->cash_amount = $this->cashAmount;
            $purchase->status = "PAYE";
            $purchase->save();

            $this->alert('success', 'Rechargement effectué avec succès');
            $this->closeModal();
            // Update statuses
            $this->emit('refreshList');
        } else {
            $this->alert('warning', "Une erreur s'est produite, merci de contacter le support technique.");
        }
    }
    */
    public function cancelled() {}

    public function setStep($newStep)
    {
        $this->step = $newStep;
    }


    public function paiementTotal()
    {
        $this->setStep($this->determineStep());
    }

    public function paiementMixte()
    {
        $this->setStep($this->determineStep(3));
    }

    public function paiementCash()
    {
        $this->setStep(4);
        $this->cashAmount = $this->amountTotal;
    }

    private function determineStep($defaultStep = 2)
    {
        $kyc = $this->depotvente->farmer->kyc ?? null;

        $messages = [
            '-1' => "La carte du producteur n'est pas activée. Le paiement sera effectué en espèces.",
            '0'  => "La carte du producteur est limitée à 200 000 FCFA.",
            '1'  => "La carte du producteur est limitée à 2 000 000 FCFA.",
            null => "La carte du producteur est limitée à 2 000 000 FCFA."
        ];

        $limits = [
            '-1' => null,
            '0'  => 200000,
            '1'  => 2000000,
            null => 2000000
        ];

        if (isset($messages[$kyc])) {
            $this->alert('warning', $messages[$kyc], ['timer' => 5000]);
        }

        $this->amountMaxCard = $limits[$kyc] ?? null;

        if ($kyc == "-1") {
            // **Cas KYC interdit → Tout en cash**
            $this->cashAmount = $this->amountTotal; // Assurez-vous qu'il est bien défini
            $this->cardAmount = 0;


            return 4;
        }
        return $defaultStep;
    }

    public function prevStep()
    {
        $this->step = 1;
    }

    public function limitCarte($kyc)
    {
        if ($kyc == "-1") {

            $this->cashAmount = $this->amountTotal;
            //dd($this->cashAmount);
            $this->alert('warning', 'La carte du producteur n\'est pas activée. Le paiement sera effectué en espèces.');
            return 4;
        }

        if ($kyc == 0) {
            $this->alert('warning', 'La carte du producteur est limité a 200 000 FCFA.');
            $this->amountMaxCard = 200000;
            return 3;
        }

        if ($kyc == 1 || $kyc == null) {
            $this->alert('warning', 'La carte du producteur est limité a 2 000 000 FCFA.');
            $this->amountMaxCard = 2000000;
            return 3;
        }
    }

    public function save()
    {
        if (is_null($this->cashAmount)) {
            $this->cashAmount = 0;
        }
        $this->validate();
        $this->alert('warning', 'Confirmer le paiement', [
            'showDenyButton' => true,
            'denyButtonText' => 'Confirmer',
            'showCancelButton' => true,
            'cancelButtonText' => 'Annuler',
            'onDenied' => 'denied',
            'onDismissed' => 'cancelled',
            'timer' => 30000,
        ]);

        sleep(1);
        $this->emit('refreshList');
    }

    public function render()
    {
        $this->amountTotal = $this->depotvente->purchase->purchaseItems->reduce(function ($total, $item) {
            return $total + $item->amount;
        });

        $this->soldeAgribusiness = $this->agribusinessSolde();
        $data = [
            'soldeAgribusiness' => $this->soldeAgribusiness,
        ];
        return view('livewire.depot-vente.paiement-depot-vente', $data);
    }
}
