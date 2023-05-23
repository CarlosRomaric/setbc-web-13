<?php

namespace App\Http\Livewire\Speculation;

use App\Models\Speculation;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class Edit extends ModalComponent
{
    use LivewireAlert;

    public $speculation;

    protected $rules = [
        'speculation.speculation_name' => 'required|string',
    ];

    public function mount(Speculation $speculation)
    {
        $this->speculation = $speculation;
    }

    public function update()
    {
        $this->validate();

        $this->speculation->update();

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
        return view('livewire.speculation.edit', [
            "speculations" => Speculation::orderBy('name')->get()
        ]);
    }

}
