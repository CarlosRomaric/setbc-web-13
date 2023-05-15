<?php

namespace App\Http\Livewire\Farmer;

use App\Models\Farmer;
use App\Models\Agribusiness;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\WithFileUploads;
use LivewireUI\Modal\ModalComponent;

class CreateFarmer extends ModalComponent
{
    use LivewireAlert, WithFileUploads, UploadPictureBasePath;

    public $farmer;
    public $picture;
	public $agribusiness_id;
    public $loading = false;

    protected $rules = [
        'farmer.identifier' => 'required|string',
        'farmer.civility' => 'required|string',
        'farmer.lastname' => 'required|string',
        'farmer.firstname' => 'required|string',
        //'farmer.gender' => 'required|string',
        'farmer.phone' => 'required|numeric|digits:10|unique:farmers,phone',
        'farmer.birthday' => 'required|string',
        'farmer.other_phone' => 'required|numeric|digits:10',
        'farmer.sub_prefecture' => 'string',
        //'farmer.birth_place' => 'required|string',
        'farmer.residence' => 'required|string',
        //'farmer.delegation' => 'required|string',
        'picture' => 'nullable|image',
    ];

    public function mount()
    {
        $this->farmer = $farmer ?? new Farmer();
    }

    public function save()
    {   
        $this->loading = true;
        $this->validate();
      
        if ($this->picture) {
            $this->farmer->picture = $this->picture->store($this->getBasePath(), 'public');
        }
		 
        if (auth()->user()->isAgribusinessAdmin()) {
    
       		if(is_null($this->agribusiness_id)){
        		$this->farmer->agribusiness_id = auth()->user()->agribusiness_id;
        		$this->farmer->delegation = auth()->user()->agribusiness->delegation->delegation_name;
            }else{
            	$this->farmer->agribusiness_id = $this->agribusiness_id;
        		$agribusiness = Agribusiness::find($this->agribusiness_id);
		        $this->farmer->delegation = $agribusiness->delegation->delegation_name;
            }
        
        	$agribusiness = Agribusiness::find($this->farmer->agribusiness_id);
        	$this->farmer->departement = $agribusiness->departement;
        }

        if (auth()->user()->isBuyerAdmin()) {
            $this->farmer->buyer_id = auth()->user()->buyer_id;
        }
        $this->farmer->save();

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
   		$agribusinesses = Agribusiness::all();
        return view('livewire.farmer.create-farmer',compact('agribusinesses'));
    }
}
