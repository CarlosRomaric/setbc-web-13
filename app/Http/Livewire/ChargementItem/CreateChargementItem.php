<?php

namespace App\Http\Livewire\ChargementItem;

use App\Models\ChargementItem;
use App\Models\Chargement;
use App\Models\StorageChargement;
use App\Models\Speculation;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;

class CreateChargementItem extends ModalComponent
{
    use LivewireAlert, WithFileUploads;

	public $chargement_item;
	public $storages;
	public $load_quantity;

    protected $rules = [
        'chargement_item.user_id' => 'required|exists:users,id',
        'chargement_item.storage_id' => 'required|required|exists:storages,id',
        'chargement_item.chargement_id' => 'required|required|exists:chargements,id',
        'chargement_item.weight' => 'required|numeric|min:0.1'
    ];

    public function mount(Chargement $chargement)
    {
        $this->chargement_item = new ChargementItem;
        $this->chargement = $chargement;
        $this->load_quantity =  $this->chargement->chargementItems->reduce(function ($t, $item) {
                                    return $t + $item->weight;
                                }, 0);
        $this->speculation = $this->chargement->speculation_id;
        $this->get_stock();
    }

    public function save()
    {       	

        $this->chargement_item->user_id = auth()->user()->id;
        $this->chargement_item->chargement_id = $this->chargement->id;
        $this->validate();

        if($this->load_quantity+$this->chargement_item->weight>$this->chargement->quantity){

            $weight = $this->chargement->quantity-$this->load_quantity;

            $this->alert('error', "$this->load_quantity Kg ont déjà été chargé veuillez saisir une quantité inférieur ou égale à $weight Kg", [
                'position' => 'top-end',
                'timer' => 5000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);
            return false;
        }

        $this->chargement_item->save();
    	
        $this->alert('success', 'Chargement enregistrer avec succès.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
            'text' => '',
            'width' => '300',
        ]);
    
        $this->closeModal();
        $this->emit('refreshList');
    }

    public function get_stock(){

        $speculation_data = Speculation::find($this->speculation);

        foreach($this->chargement->storages as $data):

            $data->stock = $speculation_data->speculation_name=='Cacao' ? $data->getCacaoStockAttribute() : $data->getCafeStockAttribute() ;
            $this->storages[] = $data;
            
        endforeach;
    }

    public function render()
    {
        return view('livewire.chargement-item.create-chargement-item',['storages'=>[]]);
    }
}
