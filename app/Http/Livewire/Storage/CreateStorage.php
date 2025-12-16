<?php

namespace App\Http\Livewire\Storage;

use App\Models\Storage;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use Carbon\Carbon;


class CreateStorage extends ModalComponent
{
    use LivewireAlert;

    public $name;
    public $description;
    public $town;
    public $loading = false;

    protected $rules = [
        'name' => 'required|string',
        'description' => 'nullable|string',
        'town' => 'required|string',
    ];

    public function mount()
    {
        // Initialiser les propriétés individuellement
        $this->name = '';
        $this->description = '';
        $this->town = '';
    }

    public function save()
    {
        $this->validate();

        $storage = new Storage();
        $storage->name = $this->name;
        $storage->description = $this->description;
        $storage->town = $this->town;

        if (auth()->user()->isBuyerAdmin()) {
            $storage->buyer_id = auth()->user()->buyer_id;
        }

        if (auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur()) {
            $storage->agribusiness_id = auth()->user()->agribusiness_id;
        }

        $storage->save();

        $this->reset(['name', 'description', 'town']);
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
        return view('livewire.storage.create-storage');
    }
}
