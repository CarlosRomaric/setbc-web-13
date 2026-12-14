<?php

namespace App\Http\Livewire\Chargement;

use Log;
use App\Models\Chargement;
use App\Models\Speculation;
use App\Models\Certification;
use App\Models\User;
use App\Jobs\SendSmsJob;

use Illuminate\Support\Facades\DB;
use LivewireUI\Modal\ModalComponent;
use Illuminate\Support\Facades\Session;
use App\Support\QuantiteACharger;
use Jantinnerezo\LivewireAlert\LivewireAlert;

class EditChargement extends ModalComponent
{
    use LivewireAlert;

	public $chargement;
    public $load_quantity;
	public $user;
	public $fullname;
	public $date;
    public $speculation;
    public $certification;
    public $certif;
    public $storages = [];
    public $storage_id;
    public $showStores;
    public $quantityToLoad;
    public $loading = false;
    // public $certificationData;

    protected $rules = [
        'chargement.user_id' => 'required|exists:users,id',
        'chargement.quantity' => QuantiteACharger::REGLE,
        // 'chargement.load_quantity' => 'required|numeric|min:0.1',
        'chargement.date' => 'required|date',
        'storage_id' => 'required|array',
    ];

    protected function messages()
    {
        return QuantiteACharger::messages('chargement.quantity');
    }

    public function mount(Chargement $chargement)
    {
        Log::info("inside edit chargement modal");

        $this->chargement = $chargement;
      
        $this->load_quantity =  $this->chargement->chargementItems->reduce(function ($t, $item) {
                                    return $t + $item->weight;
                                }, 0);
        $this->user = $this->chargement->user;
        $this->speculation = $this->chargement->speculation_id;
        $this->fullname = $this->user->firstname.' '.$this->user->lastname;
        $this->certification = $this->chargement->certification_id;
        Session::put('certification_id',$this->chargement->certification_id);
        $this->date = date('d/m/Y');
        if(!is_null($this->chargement->storages->first()))
        {
            $this->storage_id = $this->chargement->storages->first()->id;
        }
        
        $this->updatedSpeculation($this->speculation);
        // $this->certificationData =  Certification::where('speculation_id','=',$this->speculation)->get();
        //$this->certificationId = $this->chargement->certification_id;
        // foreach($this->chargement->storages as $data):
        //     $this->storage_id[]= $data->id;
        // endforeach;
    }

    public function update()
    {
        $this->loading = true;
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
        $this->loading = true;
        $this->storage_id = [$this->storage_id];
        $this->validate();
        
        
         //dd($this->certification);  
        $this->chargement->certification_id = $this->certification;
       
        //dd($this->chargement);
        $this->chargement->update();
        $create = $this->chargement->storages()->sync($this->storage_id);


        $phones = User::where('agribusiness_id',auth()->user()->agribusiness_id)->where('type','MAGASINIER')->pluck('phone')->toArray();
        $obj = Chargement::where('reference',$this->chargement->reference)->first();
        $weight = $obj->quantity;
        $user = auth()->user()->firstname . ' '. auth()->user()->lastname;
        $store = $obj->storages->first()->name;
        $this->sendSms($phones,$obj->reference,$weight);
        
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

    public function toggleStores()
    {
        if(!empty($this->speculation)){
            $this->showStores = true;
            $this->quantityToLoad = true;
            // $this->certificationData = Certification::where('speculation_id','=',$this->speculation)->get();
         }else{
            $this->showStores = false;
            $this->quantityToLoad = false;
            //$this->type_produit = '';
         }
         
           
    }


    public function sendSms($phones,$reference,$weight)
    {
        try {

            $addresses = $phones;
            
            $content = "SETBC | Alerte, le poids du chargement $reference a été modifié. Le nouveau poids à charger est $weight kg";
            //Sms::send($addresses, $content);
            SendSmsJob::dispatch($addresses, $content)->onQueue('sms');

        } catch (Exception $e) {
            Log::error($e->getMessage());
        }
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
        // dump(session()->get('speculation_id'));
        return view('livewire.chargement.edit-chargement',['storages'=>auth()->user()->agribusiness->storages]);
    }

}
