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
        //dd($this->rib);
    }

    public function render()
    {
        $this->banks = $this->listOfBank();
        
        return view('livewire.rechargement.rib-panelys');
    }
}
