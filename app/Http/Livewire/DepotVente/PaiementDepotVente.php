<?php

namespace App\Http\Livewire\DepotVente;

use App\Models\Depotvente;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Panelys\Push\Facades\Push as PanelysPush;
use Exception;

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

    public function mount(Depotvente $depotvente){
        $this->depotvente = $depotvente;

        $this->amount_carte = $depotvente->purchase->purchaseItems->reduce(function ($total , $item){
            return  $total + $item->amount;
         }); 
        $this->posId = auth()->user()->agribusiness->pos_id;
      
    }
    
    public function save(){
        try {
        $this->result = PanelysPush::transferByMatricule($this->amount_carte, $this->posId, $this->depotvente->agribusiness->phone, $this->depotvente->farmer->identifier);
        }catch(Exception $e) {
        	$this->errorReason = $e->getMessage();
        }
    }
   
    public function render()
    {
        return view('livewire.depot-vente.paiement-depot-vente');
    }
}
