<?php

namespace App\Http\Livewire\Culture;

use App\Models\Culture;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class EditCulture extends ModalComponent
{
    use LivewireAlert;

    public $culture;

    protected $rules = [
        'culture.name' => 'required|string'
    ];

    public function mount(Culture $culture)
    {
        $this->culture = $culture;
    }

    public function update()
    {
        $this->validate();

        $this->culture->update();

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
        return view('livewire.culture.edit-culture');
    }

}
