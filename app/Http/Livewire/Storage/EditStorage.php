<?php

namespace App\Http\Livewire\Storage;

use App\Models\Storage;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class EditStorage extends ModalComponent
{
    use LivewireAlert;

    public $storage;

    protected $rules = [
        'storage.name' => 'required|string',
        'storage.description' => 'nullable|string',
        'storage.town' => 'nullable|string',
    ];

    public function mount(Storage $storage)
    {
        $this->storage = $storage;
    }

    public function update()
    {
        $this->validate();
        if (auth()->user()->isBuyerAdmin()) {
            $this->storage->buyer_id = auth()->user()->buyer_id;
        }

        if (auth()->user()->isAgribusinessAdmin()) {
            $this->storage->agribusiness_id = auth()->user()->agribusiness_id;
        }
        $this->storage->update();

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

    public function render()
    {
        return view('livewire.storage.edit-storage');
    }

}
