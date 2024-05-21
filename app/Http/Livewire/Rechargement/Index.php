<?php

namespace App\Http\Livewire\Rechargement;

use Livewire\Component;

class Index extends Component
{
    public function render()
    {
       return view('livewire.rechargement.index', ['solde' => $this->agribusinessSolde()]);
    }

    private function agribusinessSolde()
    {
        $users = auth()->user();

        $object_solde = $users->getSolde();


    	if(!is_null($object_solde) && is_array($object_solde->object)){

        	foreach($object_solde->object as $data){

        		if($data->isManager){

            		return $data->balance;
            	}

        	}
        }

    	return 0;
    }
}
