<?php

namespace App\Http\Livewire\Simbox;
use App\Models\Simbox;
use App\Models\Delegation;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;



class CreateSimbox extends ModalComponent
{
    use LivewireAlert;
    use \Illuminate\Foundation\Auth\Access\AuthorizesRequests;

    public $loading = false;
    public $simbox;
    public $delegation_id;
    
    protected $rules = [
        'simbox.number_simbox'=>'required',
       
    ];

    /**
     * ⚠️ **LA PORTE EST ICI AUSSI.** Ce composant CRÉE un numéro de simbox. Il
     * est joignable par la route interne de Livewire, avec son nom pour seule
     * clé : sans ce contrôle, garder SimboxController ne fermerait que la
     * consultation, en laissant l'écriture ouverte à tout utilisateur connecté.
     */
    public function mount(Delegation $delegation)
    {
        $this->authorize(\Database\Seeders\BoCccPermissionSeeder::SIMBOX_LISTE);

        $this->delegation_id = $delegation->id;
        $this->simbox = new Simbox();
    }

    public function save(){
        $this->simbox->delegation_id =  $this->delegation_id;
        $this->simbox->number_simbox =  str_replace(' ', '', $this->simbox->number_simbox);
        $this->simbox->save();
        $this->loading = true;
        $this->validate();

        $this->reset();
        $this->closeModal();

        $this->alert('success', 'Enregistrement reussi.', [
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
        return view('livewire.simbox.create-simbox');
    }
}
