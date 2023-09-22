<?php

namespace App\Http\Livewire\Storage;

use App\Models\Storage;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use Carbon\Carbon;


class CreateStorage extends ModalComponent
{
    use LivewireAlert;

    public $storage;
    public $loading = false;
    protected $rules = [
        'storage.name' => 'required|string',
        'storage.description' => 'nullable|string',
        'storage.town' => 'nullable|string',
    ];

    public function mount()
    {
        $this->storage = $storage ?? new Storage();
    }

    public function save()
    {
        $this->validate();
        if (auth()->user()->isBuyerAdmin()) {
            $this->storage->buyer_id = auth()->user()->buyer_id;
        }

        if (auth()->user()->isAgribusinessAdmin()) {
            $this->storage->agribusiness_id = auth()->user()->agribusiness_id;
        }

        $this->storage->town = '';
        $this->storage->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $this->storage->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $this->storage->save();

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
        return view('livewire.storage.create-storage');
    }
}
