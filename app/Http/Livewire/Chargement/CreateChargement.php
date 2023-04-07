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

            $data->stock = format_amount(DB::select("SELECT SUM(`weight`) as total_weight FROM purchases,verified_purchases,purchase_items,verified_purchase_items,speculations,years WHERE purchase_items.purchase_id = purchases.id
                    AND verified_purchases.purchase_id=purchases.id  AND verified_purchase_items.status='CORRECT' AND verified_purchase_items.purchase_item_id=purchase_items.id AND years.id=purchases.year_id 
                    AND speculations.id=years.speculation_id AND speculation_name='$speculation_data->speculation_name'
                    AND verified_purchases.storage_id='$data->id'
            ")[0]->total_weight+0);

            $this->storages[] = $data;
            
        endforeach;
    }

    public function render()
    {
        return view('livewire.chargement.create-chargement',['storages'=>[]]);
    }
}
