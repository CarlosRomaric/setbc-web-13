<?php

namespace App\Http\Livewire\Buyer;

use App\Models\Delegation;
use App\Models\Buyer;
use App\Models\Departement;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class CreateBuyer extends ModalComponent
{
    use LivewireAlert;

    public $buyer;
    public $type;
    public $isBusiness = false;
    public $departements = [];

    protected $rules = [
        'buyer.name' => 'nullable|string',
        'buyer.commercial_register' => 'nullable|string|unique:buyers,commercial_register',
        'buyer.lastname' => 'required|string',
        'buyer.delegation_id' => 'required|string',
        'buyer.firstname' => 'required|string',
        'buyer.status' => 'numeric',
        'buyer.email' => 'email|unique:buyers,email',
        'buyer.phone' => 'required|numeric|digits:10|unique:buyers,phone',
        'buyer.address' => 'nullable',
        'buyer.departement' => 'nullable',
        'type' => 'required',
        'buyer.created_year' => 'required|string|min:4|max:4',
    ];

    public function mount()
    {
        $this->buyer = $buyer ?? new Buyer();
    	$this->buyer->created_year = date('Y');
    }

    public function updatedType($value)
    {
        if ($value === "ENTREPRISE") {
            $this->isBusiness = true;
        } else {
            $this->isBusiness = false;
        }
    }

    public function save()
    {
        $this->buyer->status = 0;
        $this->validate();
        $this->buyer->type = $this->type;
        $this->buyer->save();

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


    public function updatedBuyerDelegationId($value)
    {	
    	$delegation = Delegation::find($value);
    	$this->departements = Departement::where('delegation_id', '=', $delegation->identifier)->get();
    }

    public function render()
    {
        return view('livewire.buyer.create-buyer', [
            'delegations' => Delegation::orderBy('delegation_name')->get()
        ]);
    }
}
