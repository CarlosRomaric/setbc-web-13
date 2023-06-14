<?php

namespace App\Http\Livewire\Chargement;

use Livewire\Component;
use App\Models\Chargement;
use App\Models\Storage;
use App\Models\StorageChargement;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class DeleteChargement extends ModalComponent
{
    use LivewireAlert;

    public $chargement;
    public $loading = false;

    public function mount (Chargement $chargement){

        $this->chargement = $chargement;
    }

    public function destroy() {
        
        $this->loading = true;
        $storage_chargement = StorageChargement::where('chargement_id','=',$this->chargement->id)->first();
     
        $storageId = $storage_chargement->storage_id;
        //dd($storage_chargement, $storageId);
        $storage = Storage::findOrFail($storageId);
        $storage->chargements()->detach($this->chargement->id);
        
        $this->chargement->delete();
        $this->closeModal();

        $this->alert('success', 'Suppression reussie.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
            'text' => '',
            'width' => '300',
        ]);
        $this->loading = false;
        $this->emit('refreshList');
    }

    public function render()
    {
        return view('livewire.chargement.delete-chargement');
    }
}
