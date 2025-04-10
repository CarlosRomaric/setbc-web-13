<?php

namespace App\Http\Livewire\Delegue;

use App\Models\Role;
use App\Models\User;
use App\Utilities\OSms;
use App\Models\Agribusiness;
use App\Models\RechargeRequest;
use App\Models\OperationsDelegate;
use Illuminate\Support\Facades\Mail;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Log;

class RechargerDelegue extends ModalComponent
{
    use LivewireAlert;

    public $user;
    public $solde;
    public $token;
    public $amount;
    public $recharge_request;
    public $loading = false;
    public $montantMin = false;

    protected $rules = [
        'user.lastname' => 'required|string',
        'user.firstname' => 'required|string',
        'amount' => 'required'
    ];

    public function mount(User $user, RechargeRequest $recharge_request = null)
    {

        //dd($recharge_request);
        if (!is_null($recharge_request)) {
            //$this->user = $recharge_request->user;
            $this->user = $user;
        } else {
            $this->user = $user ?? new User();
        }


        $this->recharge_request = $recharge_request ?? new RechargeRequest();

        $object_solde = $this->user->getSoldeByUser(true);

        if (isset($object_solde->object) && count($object_solde->object) > 0)
            $this->solde = format_amount($object_solde->object[0]->balance);
        else
            $this->solde = 0;

        $this->amount = is_null($recharge_request) ? '' : (int) $recharge_request->amount;
    }


    public function getListeners()
    {
        return [
            'denied',
            'dismissed'
        ];
    }


    public function denied()
    {
        $this->amount = str_replace(' ', '', $this->amount);
        $true = $this->user->RechargementUser($this->user, $this->amount);

        if ($true == false) {
            $this->alert('warning', 'Api temporairement indisponible');
        } else {


            if ($true->status === true) {

                $operations = new OperationsDelegate();
                $operations->libelle = 'CREDIT';
                $operations->initiator_id = auth()->user()->id;
                $operations->delegue_id = $this->user->id;
                $operations->amount = $this->amount;
                $operations->save();

                $this->alert('success', 'Rechargement effectué avec succès');
                $this->closeModal();


                if (isset($this->recharge_request->id)) {
                    $this->recharge_request->status = 1;
                    $this->recharge_request->recharge_amount = $this->amount;
                    $this->recharge_request->update();
                }

                $this->emit('refreshList');

                $sms = new OSms();
                $sms->getTokenFromConsumerKey();
                $sms->sendSms('tel:+225' . $this->user->phone, 'tel:+225' . $this->user->phone, "Vous avez reçu un rechargement de $this->amount FCFA [SETBC]");

                // }elseif(!is_null($true->code) && $true->code==99){
                // $this->alert('warning', $true->response);
                //
            } else {
                http: //localhost/phpmyadmin/phpMyAdmin-5.2.0-all-languages/index.php?route=/sql
                $this->alert('warning', "Une erreur c'est produite merci de contacter le support technique");
            }
        }
    }

    public function cancelled() {}

    public function updatedAmount($value)
    {
        if ($value < 5000) {
            $this->montantMin = false;
        } else {
            $this->montantMin = true;
        }
    }

    private function agribusinessSolde()
    {
        $users = auth()->user();
        $object_solde = $users->getSolde();

        if (!$object_solde) {
            return "Solde indisponible";
        }

        if (is_array($object_solde->object)) {
            foreach ($object_solde->object as $data) {
                if ($data->isManager) {
                    return $data->balance;
                }
            }
        }

        return 0;
    }



    public function save()
    {
        $this->validate();
        $this->loading = true;
        $this->amount = str_replace(' ', '', $this->amount);
        $agribusiness_solde = $this->agribusinessSolde();
        Log::info("------Values:-----------");
        Log::info($this->amount);
        Log::info($agribusiness_solde);
        if ((int)$this->amount <= (int)$agribusiness_solde) {

            if ((int)$this->amount < 5000) {
                $this->montantMin = true;
            } else {
                $this->montantMin = false;
            }

            //dd($this->amount);
            $this->amount = format_amount($this->amount);


            $this->alert('warning', 'Vous êtes sur le point de recharger ' . $this->user->lastname . ' ' . $this->user->firstname . ' de ' . $this->amount . ' FCFA ?', [
                'showDenyButton' => true,
                'denyButtonText' => 'Confirmer',
                'showCancelButton' => true,
                'cancelButtonText' => 'Annuler',
                'onDenied' => 'denied',
                'onDismissed' => 'cancelled',
                'timer' => 30000,
            ]);

            //sleep(5);
            $this->loading = false;
        } else {
            $this->alert('warning', 'Solde insuffisant pour effectuer ce rechargement. Veuillez approvisionner votre compte en monnaie électronique ou réduire le montant à recharger.');
        }
    }



    public function render()
    {
        $agribusinesses = Agribusiness::all();
        return view('livewire.delegue.recharger-delegue');
    }
}
