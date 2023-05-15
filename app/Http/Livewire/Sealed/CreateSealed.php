<?php

namespace App\Http\Livewire\Sealed;

use App\Models\Culture;
use App\Models\Farmer;
use App\Models\Sealed;
use App\Models\Agribusiness;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class CreateSealed extends ModalComponent
{
    use LivewireAlert;

    public $sealed;
    public $loading = false; 
    protected $rules = [
        'sealed.number' => 'required|numeric',
        'sealed.agribusiness_id' => 'required|exists:agribusinesses,id',
    ];

    public function mount()
    {
        $this->sealed = new Sealed();
    }

    public function save()
    {
        $this->loading = true;
        $this->validate();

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
        return view('livewire.sealed.create-sealed', [
            'agribusinesses' => Agribusiness::orderBy('name')->get(),
        ]);
    }
}
