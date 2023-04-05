<?php

namespace App\Http\Livewire\Certification;

use App\Models\Certification;
use App\Models\Speculation;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class EditCertification extends ModalComponent
{
    use LivewireAlert;

    public $certification;

    protected $rules = [
        'certification.name' => 'required|string',
        'certification.code' => 'required|string',
        'certification.speculation_id' => 'required|string',
    ];

    public function mount(Certification $certification)
    {
        $this->certification = $certification;
    }

    public function update()
    {
        $this->validate();

        $this->certification->update();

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
        return view('livewire.certification.edit-certification', [
            "speculations" => Speculation::all()
        ]);
    }

}
