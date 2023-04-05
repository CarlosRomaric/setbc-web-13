<?php

namespace App\Http\Livewire\Buyer;

use App\Models\Delegation;
use App\Models\Departement;
use App\Models\Buyer;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class EditBuyer extends ModalComponent
{
    use LivewireAlert;

    public $buyer;
    public $type;
    public $isBusiness = false;
    public $departements = [];

    protected $rules = [
        'buyer.name' => 'nullable|string',
        'buyer.lastname' => 'required|string',
        'buyer.commercial_register' => 'nullable|string',
        'buyer.firstname' => 'required|string',
        'buyer.phone' => 'required||numeric|digits:10',
        'buyer.address' => 'nullable',
        'buyer.departement' => 'nullable',
        'buyer.delegation_id' => 'required|string',
        'buyer.email' => 'email',
        'type' => 'required',
        'buyer.created_year' => 'required|string|min:4|max:4',
    ];

    public function mount(Buyer $buyer)
    {
        $this->type = $buyer->type;
        $this->buyer = $buyer;
        $this->setType($buyer->type);
    	$delegation = Delegation::find($buyer->delegation_id);
    	$this->departements = Departement::where('delegation_id', '=', $delegation->identifier)->get();
    }

    public function updatedType($value)
    {
        $this->setType($value);
    }

    private function setType($value)
    {
        $this->isBusiness = $value === "ENTREPRISE";
        if ($value === "PARTICULIER") {
            $this->buyer->name = null;
        }
    }

    public function update()
    {
        $this->validate();
		$this->buyer->type = $this->type;
        $this->buyer->update();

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


    public function updatedBuyerDelegationId($value)
    {	
    	$delegation = Delegation::find($value);
    	$this->departements = Departement::where('delegation_id', '=', $delegation->identifier)->get();
    }


    public function render()
    {
        return view('livewire.buyer.edit-buyer', [
            'delegations' => Delegation::orderBy('delegation_name')->get()
        ]);
    }

}
