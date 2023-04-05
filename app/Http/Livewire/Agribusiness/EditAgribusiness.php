<?php

namespace App\Http\Livewire\Agribusiness;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Departement;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class EditAgribusiness extends ModalComponent
{
    use LivewireAlert;

    public $agribusiness;
    public $delegation;
    public $delegation_id;
    public $departements = [];

    protected $rules = [
        'agribusiness.reference' => 'required|string',
        'agribusiness.name' => 'required|string',
        'agribusiness.address' => 'required|min:4',
        'agribusiness.email' => 'email',
        'agribusiness.sms_amount' => 'required|numeric|gte:0',
        'agribusiness.city' => 'required|string',
        'agribusiness.sigle' => 'required',
        'agribusiness.departement' => 'required|string',
        'agribusiness.phone' => 'required|min:10|max:10',
        'agribusiness.manager' => 'required|string',
    ];

    public function mount(Agribusiness $agribusiness)
    {
        $this->agribusiness = $agribusiness;
        $this->delegation = $agribusiness->delegation_id;
    	$this->delegation_id = $agribusiness->delegation_id;
    	$delegation = Delegation::find($this->delegation);
    	if (session()->has('delegation_id')) {
        	$this->getDepartmentByDelegationId(session()->get('delegation_id'));
        } else {
        	$this->getDepartmentByDelegationId($this->delegation_id);
        }
    }

    public function update()
    {
        $this->validate();
        $this->agribusiness->update();

        $this->reset();
        $this->closeModal();

        $this->alert('success', 'Modification reussie.', [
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
        return view('livewire.agribusiness.edit-agribusiness', [
            'delegations' => (session()->has('delegation_id') && !is_null(session()->get('delegation_id'))) ? Delegation::orderBy('delegation_name')->where('id', '=', session()->get('delegation_id'))->get() : Delegation::orderBy('delegation_name')->get()
        ]);
    }

}
