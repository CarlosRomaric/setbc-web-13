<?php

namespace App\Http\Livewire\Year;

use App\Models\Year;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use Illuminate\Support\Facades\DB;
use App\Models\Farmer;
use App\Models\QuotaFarmer;

class EditYear extends ModalComponent
{
    use LivewireAlert;

    public $year;

   public static function closeModalOnClickAway(): bool
   {
        return false;
   }

    protected $rules = [
        'year.name' => 'required|string',
    	'year.type' => 'required|string',
        'year.year_start_at' => 'required|date',
        'year.year_end_at' => 'required|string',
        'year.price' => 'required|numeric|min:500',
        'year.yield' => 'required|numeric|min:1',
        'year.year' => 'required|date',
        'year.min_weight' => 'required|numeric|max:year.max_weight',
        'year.max_weight' => 'required|numeric',
        'year.tare' => 'required|numeric|min:1',
        'year.push_percent' => 'required|numeric|min:1|max:100',
        // ⚠️ Livewire 2 n'enregistre que les propriétés du modèle qui ont une règle :
        // sans cette ligne, la valeur saisie serait ignorée sans erreur.
        'year.pending_payments_count' => 'required|integer|min:0',
    ];

    public function mount(Year $year)
    {
        $this->year = $year;
    }

	public function getListeners()
    {
    	return [
        	'denied',
    	  	'dismissed'
    	];
	}

    public function denied() 
    {
       $this->save();
    }

    public function cancelled() 
    {
        
    }

	public function save(){
        
        $this->year->update();
    
        DB::table('quota_farmers')
        ->where('year_id', $this->year->id)
        ->delete();
        
        foreach(Farmer::all() as $farmer):

            $quota_farmer = new QuotaFarmer;
            $plots = 0;

            foreach($farmer->plot as $plot):
                $plots += $plot->area;
            endforeach;

            $quota_farmer->quota = $this->year->yield * $plots * 1.05;
            $quota_farmer->farmer_id = $farmer->id;
            $quota_farmer->year_id = $this->year->id;

            $quota_farmer->save();

        endforeach;

        //$this->reset();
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

    public function update()
    {
       $this->year->price = (string) $this->year->price;

    	$this->rules['year.min_weight']='required|numeric|min:1|max:'.$this->year->max_weight;
    	$this->rules['year.year_end_at']='required|date|after:'.$this->year->year_start_at.'|before:'.date('Y-m-d',strtotime($this->year->year_start_at.' + 1 year'));
    	$this->rules['year.year_start_at']='required|date|before:'.$this->year->year_end_at;
    
        $this->validate();
    
         $this->alert('warning', 'Êtes vous certain de vouloir modifier les paramètres de la campagne ?', [
            'showDenyButton' => true,
            'denyButtonText' => 'Oui',
            'showCancelButton' => true,
            'cancelButtonText' => 'Non',
            'onDenied' => 'denied',
            'onDismissed' => 'cancelled',
            'timer' => 30000,
        ]);
    }

    public function render()
    {
        return view('livewire.year.edit-year');
    }

}
