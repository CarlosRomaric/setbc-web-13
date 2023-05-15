<?php

namespace App\Http\Livewire\Delegation;

use App\Models\Culture;
use App\Models\Farmer;
use App\Models\Delegation;
use App\Models\Sealed;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class CreateDelegation extends ModalComponent
{
    use LivewireAlert;

    public $delegation;
    public $loading = false;
    protected $rules = [
        'delegation.matricule' => 'required|string|unique:delegations,matricule',
        'delegation.city' => 'required|string',
        'delegation.delegation_name' => 'required|string|unique:delegations,delegation_name',
        'delegation.manager_lastname' => 'required|string',
        'delegation.manager_firstname' => 'required|string',
        'delegation.manager_phone_2' => 'unique:users,phone|numeric|digits:10',
        'delegation.manager_email' => 'required|email|unique:delegations,manager_email',
        'delegation.manager_phone' => 'required|unique:users,phone|numeric|digits:10',
    ];

    public function mount()
    {
        $this->delegation = new Delegation();
    }

    public function save()
    {
       
        $this->loading = true;
        $this->validate();
        $this->delegation->save();

        $this->reset();
        $this->closeModal();

        $this->alert('success', 'Enregistrement reussi.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
            'text' => '',
            'width' => '300',
        ]);
        sleep(5);
        $this->loading = false;
        $this->emit('refreshList');
    }

    public function render()
    {
        return view('livewire.delegation.create-delegation');
    }
}
