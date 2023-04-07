<?php

namespace App\Http\Livewire\Chargement;

use App\Models\Chargement;
use App\Models\StorageChargement;
use App\Models\Speculation;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;

class CreateChargement extends ModalComponent
{
    use LivewireAlert, WithFileUploads;

	public $chargement;
	public $user;
	public $fullname;
	public $date;
    public $speculation;
    public $storages = [];
    public $storage_id = [];

    protected $rules = [
        'chargement.user_id' => 'required|exists:users,id',
        'chargement.quantity' => 'required|numeric|min:0.1',
        // 'chargement.load_quantity' => 'required|numeric|min:0.1',
        'chargement.date' => 'required|date',
        'chargement.speculation_id' => 'required|exists:speculations,id',
        'storage_id' => 'required|array',
    ];

    public function mount()
    {
        $this->chargement = new Chargement();
        $this->user = auth()->user();
        $this->fullname = $this->user->firstname.' '.$this->user->lastname;
        $this->date = date('d/m/Y');
    }

    public function save()
    {       	

        $this->chargement->user_id = $this->user->id;
        $this->chargement->speculation_id = $this->speculation;
        $this->chargement->load_quantity = 0;
        $this->chargement->date = date('Y-m-d');
        $this->validate();
        $this->chargement->save();
        $create = $this->chargement->storages()->sync($this->storage_id);
    	
        $this->alert('success', 'Chargement enregistrer avec succès.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
            'text' => '',
            'width' => '300',
        ]);
    

        $this->reset();
        $this->closeModal();
        $this->emit('refreshList');
    }

    public function updatedSpeculation($value){

        $this->storages = [];

        $speculation_data = Speculation::find($this->speculation);

        foreach(auth()->user()->agribusiness->storages as $data):

            $data->stock = $speculation_data->speculation_name=='Cacao' ? $data->getCacaoStockAttribute() : $data->getCafeStockAttribute() ;
            $this->storages[] = $data;
            
        endforeach;
    }

    public function render()
    {
        return view('livewire.chargement.create-chargement',['storages'=>[]]);
    }
}
