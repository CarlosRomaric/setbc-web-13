<?php

namespace App\Http\Livewire\Farmer;

use App\Models\Farmer;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\WithFileUploads;
use LivewireUI\Modal\ModalComponent;

class EditFarmer extends ModalComponent
{
    use LivewireAlert, WithFileUploads, UploadPictureBasePath;

    public $farmer;
    public $picture;
    public $loading = false;
    
    protected $rules = [
        'farmer.identifier' => 'required|string',
        'farmer.civility' => 'required|string',
        'farmer.lastname' => 'required|string',
        'farmer.firstname' => 'required|string',
        //'farmer.gender' => 'required|string',
        'farmer.phone' => 'required|numeric|digits:10',
        'farmer.birthday' => 'required|string',
        'farmer.other_phone' => 'required|numeric|digits:10',
        'farmer.sub_prefecture' => 'string',
        //'farmer.birth_place' => 'required|string',
        'farmer.residence' => 'required|string',
       // 'farmer.delegation' => 'required|string',
        'picture' => 'nullable|image',
    ];

    public function mount(Farmer $farmer)
    {
        $this->farmer = $farmer;
    }

    public function update()
    {
        $this->loading = true;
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
        sleep(5);
        $this->loading = false;
        $this->emit('refreshList');
    }

    public function render()
    {
        return view('livewire.farmer.edit-farmer');
    }

}
