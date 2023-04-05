<?php

namespace App\Http\Livewire\Certification;

use App\Models\Certification;
use App\Models\Speculation;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class CreateCertification extends ModalComponent
{
    use LivewireAlert;

    public $certification;

    protected $rules = [
        'certification.name' => 'required|string',
        'certification.code' => 'required|string',
        'certification.speculation_id' => 'required|string',
    ];

    public function mount()
    {
        $this->certification = $certification ?? new Certification();
    }

    public function save()
    {
        $this->validate();

        $this->certification->save();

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
        return view('livewire.certification.create-certification', [
            "speculations" => Speculation::all()
        ]);
    }
}
