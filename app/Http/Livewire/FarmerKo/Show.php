<?php

namespace App\Http\Livewire\FarmerKo;

use App\Actions\CreateFarmerFromFarmerKo;
use App\Models\Farmer;
use App\Models\FarmerKo;
use Illuminate\Support\Fluent;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\WithFileUploads;
use LivewireUI\Modal\ModalComponent;

class Show extends ModalComponent
{
    use LivewireAlert, WithFileUploads;

    public $farmer;

    public $listeners = [
        'moveToFarmer'
    ];

    public function mount(FarmerKo $farmerKo)
    {
        $this->farmer = $farmerKo;
    }

    public function showMoveConfirmDialog()
    {
        $this->alert('warning', 'Enregistrement du producteur', [
            'position' => 'center',
            'timer' => '',
            'toast' => false,
            'timerProgressBar' => false,
            'text' => 'Etes-vous sûr de bien vouloir déplacer la ligne vers les producteurs inscrits ?',
            'showConfirmButton' => true,
            'showCancelButton' => true,
            'onConfirmed' => 'moveToFarmer',
            'onDismissed' => '',
            'confirmButtonText' => 'Oui',
            'cancelButtonText' => 'Non',
            'confirmButtonColor' => '#063844',
            'cancelButtonColor' => '#b8b8b8'
        ]);
    }

    public function moveToFarmer()
    {
        if (Farmer::query()
            ->where('identifier', '=', $this->farmer->identifier)
            ->orWhere('phone', '=', $this->farmer->phone)->exists()) {
            $this->alert('success', 'Ce producteur existe déjà dans notre base de données.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);

        } else {

            (new CreateFarmerFromFarmerKo)->run($this->farmer);

            $this->closeModal();

            $this->alert('success', 'Le producteur a bien été inscrit dans la base de données.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);

            //$this->farmer->delete();
            $this->emit('refreshList');
        }
    }

    public function render()
    {
        return view('livewire.farmer-ko.show');
    }

}
