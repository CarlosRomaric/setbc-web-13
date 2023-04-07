<?php

namespace App\Http\Livewire\Agribusiness;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Departement;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class CreateAgribusiness extends ModalComponent
{
    use LivewireAlert;

    public $agribusiness;
    public $delegation;
    public $delegation_id;
    public $departements = [];

    protected $rules = [
        'agribusiness.reference' => 'required|string|unique:agribusinesses,reference',
        'agribusiness.name' => 'required|string',
        'agribusiness.delegation_id' => 'required|string',
        'agribusiness.email' => 'email|unique:agribusinesses,email',
        'agribusiness.sigle' => 'string',
        'agribusiness.address' => 'required|min:4',
        'agribusiness.city' => 'required|string',
        'agribusiness.departement' => 'required|string',
        'agribusiness.phone' => 'required|min:10|max:10',
        'agribusiness.manager' => 'required|string',
    ];

    public function mount()
    {
        $this->agribusiness = $agribusiness ?? new Agribusiness();
        $this->delegation = Delegation::find(session()->get('delegation_id'));
    	if (session()->has('delegation_id')) {
        	$this->getDepartmentByDelegationId(session()->get('delegation_id'));
        }
    }

    public function save()
    {   
    	if(!is_null($this->delegation))    
        	$this->agribusiness->delegation_id=$this->delegation->id;
    	else
        	$this->agribusiness->delegation_id = $this->delegation_id;
    
        $this->validate();
        $this->agribusiness->sms_amount=0;
        $this->agribusiness->save();

        $this->reset();
        $this->closeModal();

        $this->alert('success', 'Enregistrement reussi.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
            'text' => '',
            'width' => '300',
        ]);

        $this->emit('refreshList');
    }

    public function updatedDelegationId($value)
    {	
     	$this->getDepartmentByDelegationId($value);
    }

	private function getDepartmentByDelegationId($delegationId) 
    {
    	$delegation = Delegation::find($delegationId);
        $this->departements = Departement::where('delegation_id', '=', $delegation->identifier)->get();
    }

    public function render()
    {
        return view('livewire.agribusiness.create-agribusiness', [
            'delegations' => Delegation::orderBy('delegation_name')->get()
        ]);
    }
}
