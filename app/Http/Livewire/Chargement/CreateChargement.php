<?php

namespace App\Http\Livewire\Chargement;

use App\Models\Chargement;
use App\Models\Departement;
use App\Models\Speculation;
use App\Models\Storage;
use App\Models\Year;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use Livewire\WithFileUploads;

class CreateChargement extends ModalComponent
{
    use LivewireAlert, WithFileUploads;

	public $chargement;
	public $user;
	public $fullname;
	public $date;
    public $speculation;
    public $storages = [];
    public $storage_id;
    public $loading = false;
    public $showStores = false;
    public $storeChecked;

    

    // protected $rules = [
    //     'chargement.user_id' => 'required|exists:users,id',
    //     'chargement.quantity' => 'required|numeric|min:0.1',
    //     // 'chargement.load_quantity' => 'required|numeric|min:0.1',
    //     'chargement.date' => 'required|date',
    //     'chargement.speculation_id' => 'required|exists:speculations,id',
    //     'storage_id' => 'required|array',
    //     'speculation'=>'required'
    // ];
    
    protected $rules = [
        'chargement.quantity' => 'required|numeric|min:0.1',
        'speculation' => 'required',
        'storage_id' => 'required',
        //'date'=>'required|date',
    ];  
    

    public function mount()
    {
        $this->chargement = new Chargement();
        $this->user = auth()->user();
        $this->fullname = $this->user->firstname.' '.$this->user->lastname;
        $this->date = date('d/m/Y');
        $this->storage_id=$this->storage_id;
    }

    public function save()
    {
       
        
        $this->validate();
       
        $this->loading = true;
       
        $this->storage_id = [$this->storage_id];
      
        $this->chargement->user_id = $this->user->id;
        $this->chargement->year_id = Year::where(
            [
                ['speculation_id',$this->speculation],
                ['state',1]
            ])->first()->id;
       
        
        $this->chargement->speculation_id = $this->speculation;
        $this->chargement->load_quantity = 0;
        $this->chargement->date = date('Y-m-d');
        
        #reference create
        $departement_code = sprintf('%02d',Departement::where('name',$this->user->agribusiness->departement)->first()->code_ccc);
        $count_data = sprintf('%08d',Chargement::all()->count());
        $current_day = date('d');
        $current_year = date('y');
        $ss = substr(($current_year + $departement_code)*5,-2);
        $this->chargement->reference = "CHRG-$departement_code-$count_data-$current_day-$ss";
        #end reference create
        //dd($this->chargement);
       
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
        sleep(5);
        $this->loading = false;
        $this->emit('refreshList');
    }

    public function updatedSpeculation($value)
    {
        $this->storages = [];

        $speculation_data = Speculation::find($this->speculation);
        if(isset($speculation_data)){
            foreach(auth()->user()->agribusiness->storages as $data):

                $data->stock = $speculation_data->speculation_name=='Cacao' ? $data->getCacaoStockAttribute() : $data->getCafeStockAttribute() ;
                $this->storages[] = $data;
            endforeach;
        }
       
    }

    public function toggleStores()
    {
         if(!empty($this->speculation)){
            $this->showStores = true;
         }
           
    }

    public function render()
    {
        return view('livewire.chargement.create-chargement');
    }
}
