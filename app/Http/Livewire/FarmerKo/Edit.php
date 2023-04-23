<?php

namespace App\Http\Livewire\FarmerKo;

use App\Models\FarmerKo;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\WithFileUploads;
use LivewireUI\Modal\ModalComponent;

class Edit extends ModalComponent
{
    use LivewireAlert, WithFileUploads;

    public $farmer;
    public $picture;

    protected $rules = [
        'farmer.identifier' => 'required|string',
        'farmer.civility' => 'required|string',
        'farmer.lastname' => 'required|string',
        'farmer.firstname' => 'required|string',
        'farmer.phone' => 'required|numeric|digits:10',
        'farmer.birthday' => 'nullable|string',
        'farmer.other_phone' => 'nullable|numeric|digits:10',
        'farmer.older_phone' => 'nullable|numeric|digits:10',
        'farmer.sub_prefecture' => 'nullable|string',
        'farmer.residence' => 'nullable|string',
        'farmer.delegation' => 'nullable|string',
        'farmer.departement' => 'nullable|string',
        'picture' => 'nullable|image',
    ];

    public function mount(FarmerKo $farmerKo)
    {
        $this->farmer = $farmerKo;
    }

    public function update()
    {
        $this->validate();

        if ($this->picture) {
            $this->farmer->picture = $this->picture->store($this->getBasePath(), 'public');
        }

        if (auth()->user()->isAgribusinessAdmin()) {
            $this->farmer->agribusiness_id = auth()->user()->agribusiness_id;
        }

        if (auth()->user()->isBuyerAdmin()) {
            $this->farmer->buyer_id = auth()->user()->buyer_id;
        }
        $this->farmer->update();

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
        return view('livewire.farmer-ko.edit');
    }

}
