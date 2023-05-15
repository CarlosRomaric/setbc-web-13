<?php

namespace App\Http\Livewire\Order;

use App\Models\Order;
use App\Models\Alert;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class CreateOrder extends ModalComponent
{
    use LivewireAlert;

    public $order;
    public $loading = false;

    protected $rules = [
        'order.number' => 'required|numeric|max:1000000',
    ];

    public function mount()
    {
        $this->order = new Order();
    }

    public function save()
    {
        $this->loading = true;
        $this->validate();

        $this->order->user_id = auth()->user()->id;
        $this->order->save();

        $order_id = $this->order->id;
       	
    	$alert = new Alert;
        $alert->order_id = $order_id;
        $alert->message = "Demande de ".$this->order->number." scéllés";
        $alert->state = 0;
        $alert->save();

        $this->reset();
        $this->closeModal();

        $this->alert('success', 'Demande envoyée avec succès.', [
            'position' => 'top-end',
            'timer' => 10000,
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
        return view('livewire.order.create-order');
    }
}
