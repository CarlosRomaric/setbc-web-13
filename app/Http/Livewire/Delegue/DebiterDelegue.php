<?php

namespace App\Http\Livewire\Delegue;

use App\Models\Agribusiness;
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

    protected $rules = [
        'user.lastname' => 'required|string',
        'user.firstname' => 'required|string'
    ];

    public function mount(User $user,RechargeRequest $recharge_request=null)
    {
        $this->user = $user;
    
        $this->token = $this->user->getToken();

        if($this->token==false)
            $this->solde = 0;
    
        $object_solde = $this->user->getSoldeByUser($this->token);
    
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
       	$true = $this->user->DebitUser($this->token,$this->user,$this->amount);

    	if($true==false){
	           $this->alert('warning', 'Api temporairement indisponible');
        }else{
        
        	
        	if($true->status===true){
            	$this->alert('success', 'Rechargement effectué avec succès');
	            $this->closeModal();
            
            	$this->emit('refreshList');
            	
            	$sms = new OSms();
            	$sms->getTokenFromConsumerKey();
            	$sms->sendSms('tel:+225'.$this->user->phone,'tel:+225'.$this->user->phone, "Votre compte à été  débité de $this->amount FCFA [SETBC]");
            
	        	// }elseif(!is_null($true->code) && $true->code==99){
	        	// $this->alert('warning', $true->response);
	        	// 
	       	}else{
	        	$this->alert('warning', "Une erreur c'est produite merci de contacter le support technique");
            }
        		
        }
    }

    public function cancelled() 
    {
        
    }

    public function save()
    {
        
    	$this->solde = str_replace(' ','',$this->solde);
    	$this->amount = str_replace(' ','',$this->amount);

        if($this->solde==0){
            $this->alert('warning', 'Le solde du délégué est à 0FCFA, il ne peut être débité');
            return;
        }

        if($this->solde<$this->amount){
            $this->alert('warning', 'Le montant à débiter es supérieur au solde du délégué');
            return;
        }

         $this->alert('warning', 'Vous êtes sur le point de debiter '.$this->user->lastname.' '.$this->user->firstname.' de '.$this->amount.' FCFA ?', [
            'showDenyButton' => true,
            'denyButtonText' => 'Confirmer',
            'showCancelButton' => true,
            'cancelButtonText' => 'Annuler',
            'onDenied' => 'denied',
            'onDismissed' => 'cancelled',
            'timer' => 30000,
        ]);
    	
    }



    public function render()
    {	
   		$agribusinesses = Agribusiness::all();
        return view('livewire.delegue.debiter-delegue');
    }
}
