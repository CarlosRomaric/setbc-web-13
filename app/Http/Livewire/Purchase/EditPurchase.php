<?php

namespace App\Http\Livewire\Purchase;

use App\Models\Purchase;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class EditPurchase extends ModalComponent
{
    use LivewireAlert;

    public $purchase;
    public $loading = false;

    protected $rules = [
        'purchase.lastname' => 'required|string',
        'purchase.firstname' => 'required|string',
        'purchase.gender' => 'required|string',
        'purchase.phone' => 'required|string',
        'purchase.birthday' => 'required|string',
        'purchase.birth_place' => 'required|string',
        'purchase.residence' => 'required|string',
        'purchase.delegation' => 'required|string',
    ];

    public function mount(Purchase $purchase)
    {
        $this->purchase = $purchase;
    }

    public function update()
    {   
        $this->loading = true;
        $this->validate();
        $this->purchase->identifier = $this->purchase->phone;
        $this->purchase->update();

        $this->reset();
        $this->closeModal();

        $this->alert('success', 'Modification reussie.', [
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
        return view('livewire.purchase.edit-purchase');
    }

}
