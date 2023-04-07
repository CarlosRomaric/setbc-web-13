<?php

namespace App\Http\Livewire\Chargement;

use App\Models\Chargement;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use Illuminate\Support\Facades\DB;

class EditChargement extends ModalComponent
{
    use LivewireAlert;

	public $chargement;
    public $load_quantity;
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
        'storage_id' => 'required|array',
    ];

    public function mount(Chargement $chargement)
    {
        $this->chargement = $chargement;
        $this->load_quantity =  $this->chargement->chargementItems->reduce(function ($t, $item) {
                                    return $t + $item->weight;
                                }, 0);
        $this->user = $this->chargement->user;
        $this->speculation = $this->chargement->speculation_id;
        $this->fullname = $this->user->firstname.' '.$this->user->lastname;
        $this->date = date('d/m/Y');
        $this->updatedSpeculation($this->speculation);

        foreach($this->chargement->storages as $data):
            $this->storage_id[]= $data->id;
        endforeach;
    }

    public function update()
    {
        if($this->load_quantity>$this->chargement->quantity){

            $this->alert('error', "$this->load_quantity Kg ont déjà été chargé veuillez saisir une quantité supérieur à $this->load_quantity Kg", [
                'position' => 'top-end',
                'timer' => 5000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);
            return false;
        }

        $this->chargement->load_quantity = 0;
        $this->validate();
        $this->chargement->update();
        $create = $this->chargement->storages()->sync($this->storage_id);
        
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

    
    public function updatedSpeculation($value){

        $this->storages = [];

        foreach(auth()->user()->agribusiness->storages as $data):

            $data->stock = format_amount(DB::select("SELECT SUM(`weight`) as total_weight FROM purchases,verified_purchases,purchase_items,verified_purchase_items,speculations,years WHERE purchase_items.purchase_id = purchases.id
                    AND verified_purchases.purchase_id=purchases.id  AND verified_purchase_items.status='CORRECT' AND verified_purchase_items.purchase_item_id=purchase_items.id AND years.id=purchases.year_id 
                    AND speculations.id=years.speculation_id AND speculation_name='$this->speculation'
                    AND verified_purchases.storage_id='$data->id'
            ")[0]->total_weight+0);

            $this->storages[] = $data;
            
        endforeach;
    }

    public function render()
    {
        return view('livewire.chargement.edit-chargement',['storages'=>auth()->user()->agribusiness->storages]);
    }

}
