<?php

namespace App\Http\Livewire\Speculation;

use App\Models\Speculation;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class Create extends ModalComponent
{
    use LivewireAlert;

    public $speculation;

    protected $rules = [
        'speculation.speculation_name' => 'required|string',
    ];

    public function mount()
    {
        $this->speculation = $speculation ?? new Speculation();
    }

    public function save()
    {
        $this->validate();

        $this->speculation->save();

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
        return view('livewire.speculation.create', [
            "speculations" => Speculation::orderBy('name')->get()
        ]);
    }
}
