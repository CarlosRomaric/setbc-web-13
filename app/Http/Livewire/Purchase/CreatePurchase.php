<?php

namespace App\Http\Livewire\Purchase;

use App\Models\Purchase;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class CreatePurchase extends ModalComponent
{
    use LivewireAlert;

    public $purchase;

    protected $rules = [
        'purchase.lastname' => 'required|string',
        'purchase.firstname' => 'required|string',
        'purchase.gender' => 'required|string',
        'purchase.phone' => 'required|string|unique:purchases,phone',
        'purchase.birthday' => 'required|string',
        'purchase.birth_place' => 'required|string',
        'purchase.residence' => 'required|string',
        'purchase.delegation' => 'required|string',
    ];

    public function mount()
    {
        $this->purchase = $purchase ?? new Purchase();
    }

    public function save()
    {
        $this->validate();
        $this->purchase->identifier = $this->purchase->phone;
        $this->purchase->agribusiness_id = auth()->user()->agribusiness_id;
        $this->purchase->save();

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

    public function render()
    {
        return view('livewire.purchase.create-purchase');
    }
}
