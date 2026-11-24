<?php

namespace App\Http\Livewire\Year;

use App\Models\Year;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use Illuminate\Support\Facades\DB;
use App\Models\Farmer;
use App\Models\QuotaFarmer;

class ShowYear extends ModalComponent
{
    use \Illuminate\Foundation\Auth\Access\AuthorizesRequests;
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
        'year.price' => 'required|string|max:4',
        'year.yield' => 'required|numeric',
        'year.year' => 'required|numeric',
        'year.min_weight' => 'required|numeric|max:year.max_weight',
        'year.max_weight' => 'required|numeric',
        'year.push_percent' => 'required|numeric|min:1|max:100',
    ];

    public function mount(Year $year)
    {
        // Lecture seule, mais elle affiche prix et paramètres de la campagne :
        // même droit que la liste des campagnes. Voir EditYear::mount().
        $this->authorize('CAMPAGNE LISTE');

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

    public function render()
    {
        return view('livewire.year.show-year');
    }

}
