<?php

namespace App\Http\Livewire\Chargement;

use App\Models\Year;
use App\Models\Storage;
use App\Models\Chargement;
use App\Models\Departement;
use App\Models\Speculation;
use App\Models\Certification;
use App\Models\User;
use App\Jobs\SendSmsJob;

use Livewire\WithFileUploads;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Carbon\Carbon;

class CreateChargement extends ModalComponent
{
    use LivewireAlert, WithFileUploads;

	public $chargement;
	public $user;
	public $fullname;
	public $date;
    public $speculation;
    public $certification;
    // public $type_produit = '';
    public $storages = [];
    public $storage_id;
    public $loading = false;
    public $showStores = false;
    public $quantityToLoad = false;
    //public $typeProduct = false;
    public $storeChecked;
    public $disableCertification;
    public $certificationData;

    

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
        'certification'=>' required'
        //'type_produit'=>'required'
        //'date'=>'required|date',
    ];  
    

    public function mount()
    {
        $this->chargement = new Chargement();
        $this->user = auth()->user();
        $this->fullname = $this->user->firstname.' '.$this->user->lastname;
        $this->date = date('d/m/Y');
        $this->disableCertification = false;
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
        $this->chargement->certification_id = $this->certification;
       // $this->chargement->type_produit = $this->type_produit;
        
        #reference create
        $departement_code = sprintf('%02d',Departement::where('name',$this->user->agribusiness->departement)->first()->code_ccc);
        $count_data = sprintf('%08d',Chargement::all()->count());
        $current_day = date('d');
        $current_year = date('y');
        $ss = substr(($current_year + $departement_code)*5,-2);
        $this->chargement->reference = "CHRG-$departement_code-$count_data-$current_day-$ss";
        #end reference create
        //dd($this->chargement);
        $this->chargement->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $this->chargement->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $this->chargement->save();
        $create = $this->chargement->storages()->attach($this->storage_id);

        $this->alert('success', 'Chargement enregistré avec succès.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
            'text' => '',
            'width' => '300',
        ]);

        $this->reset();
        $this->closeModal();
        // sleep(5);
        //send sms notification
        $phones = User::where('agribusiness_id',auth()->user()->agribusiness_id)->where('type','MAGASINIER')->pluck('phone')->toArray();
        $obj = Chargement::where('reference',"CHRG-$departement_code-$count_data-$current_day-$ss")->first();
        $weight = $obj->quantity;
        $user = auth()->user()->firstname . ' '. auth()->user()->lastname;
        $store = $obj->storages->first()->name;
        $this->sendSms($phones,$weight,$user, $store);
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
        //$this->disableCertification = true;
       
    }

    public function toggleStores()
    {
        if(!empty($this->speculation)){
            $this->showStores = true;
            $this->quantityToLoad = true;
            $this->certificationData = Certification::where('speculation_id','=',$this->speculation)->get();
         }else{
            $this->showStores = false;
            $this->quantityToLoad = false;
            //$this->type_produit = '';
         }
         
           
    }


    public function sendSms($phones,$weight,$adg,$store)
    {
        try {

            $addresses = $phones;
            array_push($addresses,'0710245525');
            
            // $content = "Une nouvelle Chargement de $weight kg est requise par $adg du magasin suivant: $store";
            $content = "SETBC | Alerte. Nouveau chargement. Pour commencer le chargement, allez dans le menu 'démarrer un chargement'.";
            //Sms::send($addresses, $content);
            SendSmsJob::dispatch($addresses, $content)->onQueue('sms');

        } catch (Exception $e) {
            Log::error($e->getMessage());
        }
    }

    // public function toggleTypeProduct()
    // {
    //     if(!empty($this->speculation)){
    //         //$this->typeProduct = true;
    //         if ($this->type_produit=== '') {
    //             $this->certification = '';
    //             $this->disableCertification = true;
    //         } elseif($this->type_produit === 'Certifié') {
    //             $this->disableCertification = false;
    //         } elseif($this->type_produit === 'Ordinaire') {
    //             $this->certification = '';
    //             $this->disableCertification = true;
    //         } 
    //     }
    // }


    public function render()
    {
        return view('livewire.chargement.create-chargement');
    }
}
