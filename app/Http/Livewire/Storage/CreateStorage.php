<?php

namespace App\Http\Livewire\Storage;

use App\Models\Storage;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use Carbon\Carbon;


class CreateStorage extends ModalComponent
{
    use LivewireAlert;

    public $storage = [
        'name' => '',
        'description' => '',
        'town' => '',
    ];

    public $loading = false;
    protected $rules = [
        'storage.name' => 'required|string',
        'storage.description' => 'nullable|string',
        'storage.town' => 'required|string',
    ];

    public function mount()
    {
        $this->storage = new Storage();
    }

    public function save()
    {
        $this->validate();

        $model = new Storage();
        $model->fill($this->storage);

       if (auth()->user()->isBuyerAdmin()) {
            $model->buyer_id = auth()->user()->buyer_id;
        }

       if (auth()->user()->isAgribusinessAdmin()) {
            $model->agribusiness_id = auth()->user()->agribusiness_id;
        }


        $model->save();

        $this->reset('storage');
        $this->closeModal();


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
