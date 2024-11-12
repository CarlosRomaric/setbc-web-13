<?php

namespace App\Http\Livewire\Delegue;

use App\Models\Agribusiness;
use App\Models\OperationsDelegate;
use App\Models\Role;
use App\Models\RechargeRequest;
use App\Models\User;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use Illuminate\Support\Facades\Mail;
use App\Utilities\OSms;

class DebiterDelegue extends ModalComponent
{
    use LivewireAlert;

    public $user;
	public $solde;
	public $token;
	public $amount;
	public $recharge_request;
    public $loading = false;

    protected $rules = [
        'user.lastname' => 'required|string',
        'user.firstname' => 'required|string',
        'amount'=>'required'
    ];

    public function mount(User $user,RechargeRequest $recharge_request=null)
    {
        $this->user = $user;
        $object_solde = $this->user->getSoldeByUser(true);

        if(isset($object_solde->object) && count($object_solde->object)>0)
            $this->solde = format_amount($object_solde->object[0]->balance);
        else
            $this->solde = 0;

    	$this->amount='';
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
        $this->amount = str_replace(' ','',$this->amount);
        $this->solde = str_replace(' ','',$this->solde);

        if($this->solde >= $this->amount){
            $result = $this->user->DebitUser($this->token,$this->user,$this->amount);

            if(! $result){
                $this->alert('warning', 'API temporairement indisponible.');
            } else {

                if ($result->status) {

                    /**
                     * ajout dans la table des operations
                     */

                    $operations = new OperationsDelegate();
                    $operations->libelle = 'DEBIT';
                    $operations->initiator_id = auth()->user()->id;
                    $operations->delegue_id = $this->user->id;
                    
                    $operations->amount = $this->amount;
                    $operations->save();

                    $this->alert('success', 'Débit effectué avec succès.');
                    $this->closeModal();

                    $this->emit('refreshList');

                    $sms = new OSms();
                    $sms->getTokenFromConsumerKey();
                    $sms->sendSms('tel:+225'.$this->user->phone,'tel:+225'.$this->user->phone, "Votre compte à été  débité de $this->amount FCFA [SETBC]");
                } else {
                    $this->alert('warning', "Une erreur c'est produite merci de contacter le support technique");
                }
            }
        }else{
            $this->alert('warning','Le montant à débiter est doit solde de la coopérative');
        }
    	
    }

    public function cancelled()
    {

    }

    public function save()
    {
        $this->validate();
    	$this->solde = str_replace(' ','',$this->solde);
    	$this->amount = str_replace(' ','',$this->amount);
        $this->loading = true;

        // $this->amount = format_amount($this->amount);
        $this->loading = true;

        if ($this->solde == 0) {
            $this->alert('warning', 'Le solde du délégué est à 0FCFA, il ne peut être débité');
            return;
        }

        if ( (int)$this->solde < (int)$this->amount) {
            $this->alert('warning', 'Le montant à débiter est supérieur au solde du délégué');
            return;
        }

         $this->alert('warning', 'Vous êtes sur le point de débiter '.$this->user->lastname.' '.$this->user->firstname.' de '.$this->amount.' FCFA ?', [
            'showDenyButton' => true,
            'denyButtonText' => 'Confirmer',
            'showCancelButton' => true,
            'cancelButtonText' => 'Annuler',
            'onDenied' => 'denied',
            'onDismissed' => 'cancelled',
            'timer' => 30000,
        ]);
        sleep(5);
        $this->loading = false;
    }

    public function render()
    {
        return view('livewire.delegue.debiter-delegue');
    }
}
