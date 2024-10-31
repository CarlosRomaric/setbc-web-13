<?php

namespace App\Http\Livewire\Rechargement;

use Livewire\Component;
use App\Http\Clients\PushClient;
use LivewireUI\Modal\ModalComponent;

class RibPanelys extends ModalComponent
{
    public $banks;
    public $choiceBank;
    public $rib;

    public function rechargement()
    {

    }

    public function listOfBank()
    {
        $pushClient = new PushClient();
     
        $listOfBanks = $pushClient->listOfBanks();

        if(!is_null($listOfBanks) && $listOfBanks->object != null){
            return $listOfBanks->object;   
        }

        return [];
    }

    public function updateChoiceBank($value)
    {
        $this->rib = $value;
    }

    public function render()
    {
        $this->banks = $this->listOfBank();
        $data = [
            'bannks'=>$this->banks
        ];
        
        return view('livewire.rechargement.rib-panelys');
    }
}
