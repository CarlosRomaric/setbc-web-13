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
    	$token = $users->getToken();
    	//var_dump($token);
    	if($token==false)
    		return 0;
    
        $object_solde = $users->getSolde($token);
    
    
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
