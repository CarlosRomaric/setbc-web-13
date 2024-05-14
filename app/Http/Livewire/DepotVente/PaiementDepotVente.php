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
    public $year;
    public $user;
    public $posId;
    public $result;
    public $errorReason;
    public $loading = false;

    public function mount(Depotvente $depotvente){
        $this->depotvente = $depotvente;

        $this->amount_carte = $depotvente->purchase->purchaseItems->reduce(function ($total , $item){
            return  $total + $item->amount;
         }); 
        $this->posId = auth()->user()->agribusiness->pos_id;
      
    }
    public function getListeners()
    {
    	return [
        	'denied',
    	  	'dismissed',
    	];
	}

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
    
    public function save(){
        
        //    try {
        //     $this->result = PanelysPush::transferByMatricule($this->amount_carte, $this->posId, $this->depotvente->agribusiness->phone, $this->depotvente->farmer->identifier);
        //     }catch(Exception $e) {
        //         $this->errorReason = $e->getMessage();
        //     }
        $this->loading = true;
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
       $this->loading = false;
       $this->emit('refreshList');
    }
   
    public function render()
    {
        return view('livewire.depot-vente.paiement-depot-vente');
    }
}
