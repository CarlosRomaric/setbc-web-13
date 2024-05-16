<?php

namespace App\Http\Livewire\DepotVente;

use App\Models\Depotvente;
use App\Models\Purchase;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Panelys\Push\Facades\Push as PanelysPush;
use Exception;
use Log;
class PaiementDepotVente extends ModalComponent
{
    use LivewireAlert;
    public $depotvente;
    public $amount_carte;

    public $soldeAgribusiness;
    public $amountTotal, $cashAmount, $cardAmount, $percentMinCash, $amountMinCard, $amountMaxCard;
    //public $modePayment;
    public $year;
    public $user;
    public $posId;
    public $result;
    public $visibleAmountToEnter = 0;
    public $errorReason;
    //public $loading = false;
    public $step = 1;

    public function rules(){
        $rules = [
            "cashAmount"=>"required",
            "cardAmount"=>["required"],
        ];
       
        return $rules;
    }

    public function messages(){
        
        $messages = [
        
          'cashAmount.required'=>'le montant à régler en espèce est obligatoire',
          'cardAmount.required'=>'le montant à régler sur la carte du producteur est obligatoire',
   
        ];

        return $messages;
    }

    public function mount(Depotvente $depotvente){
        $this->depotvente = $depotvente;

        $this->amount_carte = $depotvente->purchase->purchaseItems->reduce(function ($total , $item){
            return  $total + $item->amount;
         });
        $this->cardAmount = $this->amount_carte;
        $this->cashAmount = 0;
        $this->amountMinCard = $this->amount_carte - ($this->amount_carte * 0.1);
        $this->amountMaxCard = $this->amount_carte + 1;
        $this->posId = auth()->user()->agribusiness->pos_id;
       
    }
    public function updatedCardAmount($value){

        $value = trim($value);
       $this->amount_carte = trim($this->amount_carte);

        if(($value==='' || $value==0)){
            

            $this->cashAmount = (int)$this->amount_carte;
            $this->cashAmount = format_amount($this->cashAmount);

        }elseif($value > 0 && $value < $this->amountMinCard){

            
            //dd($value);
            $this->cardAmount = (int)$value;
           // dd($this->cardAmount);
            $this->cashAmount =  $this->amount_carte - $this->cardAmount;
            $this->cashAmount =  format_amount($this->cashAmount);

        }else{

            $this->cardAmount = format_amount((int)$this->amount_carte);
            $this->cashAmount = 0;
            $this->cashAmount = format_amount($this->cashAmount);
        }
        
       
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

    	return 0;
    }
    
    // public function updatedModePayment($value){
    //    $this->visibleAmountToEnter = false;
    //    if($value == 'mixte'){
    //      $this->visibleAmountToEnter = true;
    //    }else{
    //     $this->visibleAmountToEnter = false;
    //    }
    // }

    public function denied(){
           
                $purchase=Purchase::find($this->depotvente->purchase_id);

                $this->result = PanelysPush::transferByMatricule($this->amount_carte, $this->posId, '225'.$this->depotvente->agribusiness->phone, $this->depotvente->farmer->identifier,$purchase->reference);
              

                Log::info(json_encode($this->result));
                if(isset($this->result['success'])){
                    if($this->result['success']==true)
                    {
                        
                        $this->depotvente->status = 1;
                        $this->depotvente->save();
                        $purchase=Purchase::find($this->depotvente->purchase_id);
                        $purchase->amount_push = $this->amount_carte;
                        $purchase->save();
                        $this->alert('success', 'Rechargement effectué avec succès');
                        $this->closeModal();
                        $this->emit('refreshList');
                    }else{
                        $this->alert('warning', "Une erreur c'est produite merci de contacter le support technique");
                    }
                }else{
                    $this->alert('warning', "Une erreur c'est produite merci de contacter le support technique");
                }
                
    }

    public function cancelled() 
    {
        
    }

    public function nextStep()
    {
        $this->step++;
    }

    public function prevStep()
    {
        $this->step--;
    }
    
    public function save(){
        
        //    try {
        //     $this->result = PanelysPush::transferByMatricule($this->amount_carte, $this->posId, $this->depotvente->agribusiness->phone, $this->depotvente->farmer->identifier);
        //     }catch(Exception $e) {
        //         $this->errorReason = $e->getMessage();
        //     }
        $this->validate();
        //$this->loading = true;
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
       //$this->loading = false;
       $this->emit('refreshList');
    }
   
    public function render()
    {
        $this->amountTotal =  $this->depotvente->purchase->purchaseItems->reduce(function ($total , $item){
            return  $total + $item->amount;
         });
        $this->soldeAgribusiness = $this->agribusinessSolde();
        $data = [
            'soldeAgribusiness'=> $this->soldeAgribusiness,
            'amountTotal'=>$this->amountTotal
        ];
        return view('livewire.depot-vente.paiement-depot-vente', $data);
    }
}
