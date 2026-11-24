<?php

namespace App\Http\Livewire\Year;

use App\Models\Year;
use App\Models\Farmer;
use App\Models\QuotaFarmer;
use App\Models\Speculation;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use Carbon\Carbon;

class CreateYear extends ModalComponent
{
    use \Illuminate\Foundation\Auth\Access\AuthorizesRequests;
    use LivewireAlert;

    public $year;

    public static function closeModalOnClickAway(): bool
    {
        return false;
    }

    protected $rules = [
    	//'year.name' => 'unique:years,name|required|string',
    	'year.type' => 'required|string',
    	'year.speculation_id' => 'required|string',
        'year.year_start_at' => 'required|date',
        'year.month_start_at' => 'required|string',
        'year.month_end_at' => 'required|string',
        'year.year_end_at' => 'required|date',
        'year.price' => 'required|numeric|min:500',
        'year.yield' => 'required|numeric|min:1',
        'year.year' => 'required|date',
        'year.min_weight' => 'required|numeric|min:1',
        'year.max_weight' => 'required|numeric|min:1',
        'year.tare' => 'required|numeric|min:1',
        'year.tolerance_min_chargement' => 'required|numeric|min:1',
        'year.tolerance_max_chargement' => 'required|numeric|min:1',
        'year.push_percent' => 'required|numeric|min:1|max:100',
        // Renvoyée par GET /api/v1/pending-payment-limits. Vide = pas de limite.
        'year.pending_payments_limit' => 'nullable|integer|min:0',
	    // speculation_id
    ];

    public $months = [
        'janvier',
        'février',
        'mars',
        'avril',
        'mai',
        'juin',
        'Juillet',
        'Août',
        'Septembre',
        'Octobre',
        'Novembre',
        'Decembre'
    ];

    /**
     * ⚠️ Droit vérifié dans le composant : la modale s'ouvre depuis n'importe
     * quelle page par Livewire.emit('openModal', 'year.create-year'), masquer
     * le bouton ne suffit pas. Voir EditYear::mount().
     */
    public function mount()
    {
        $this->authorize('CAMPAGNE AJOUT');

        $this->year = new Year();
        $this->year->year = date('Y-m-d');
        $this->year->year_start_at = date('Y-m-d');
        $this->year->month_start_at = date('m');
        $this->year->month_end_at = date('m');
        $this->year->year_end_at = date('Y-m-d',strtotime(date('Y-m-d').' + 1 days'));
        $this->year->pending_payments_limit = null;
       
    }

    public function save()
    {
        // Revérifié à l'enregistrement : c'est une nouvelle requête.
        $this->authorize('CAMPAGNE AJOUT');

    	$this->rules['year.min_weight']='required|numeric|min:0|max:'.$this->year->max_weight;
    	$this->rules['year.year_end_at']='required|date|after:'.$this->year->year_start_at.'|before:'.date('Y-m-d',strtotime($this->year->year_start_at.' + 1 year'));
    	$this->rules['year.year_start_at']='required|date|before:'.$this->year->year_end_at;
    
        $this->validate();
        $this->year->state = 0;

        /*
         * ⚠️ LE NOM N'EST PAS SAISI : IL EST CALCULÉ.
         *
         * Le champ « Libellé » a été retiré de ce formulaire en avril 2023, mais
         * rien ne le remplaçait : en local (MySQL) la création échouait
         * (« Field 'name' doesn't have a default value »), et en qualité comme
         * en production (SQL Server, colonne nullable) elle créait une campagne
         * SANS NOM, que le mobile recevait avec year_name = null.
         *
         * On reprend le format des campagnes existantes en production :
         *   « Campagne principale 2026-2027 » = type + année de début + année de fin.
         */
        $this->year->name = self::nomDeCampagne(
            (string) $this->year->type,
            (string) $this->year->year_start_at,
            (string) $this->year->year_end_at
        );

        // Champ vidé = « » : SQL Server en ferait 0 (aucun paiement autorisé).
        // Vide veut dire pas de limite, donc NULL. Voir EditYear::limiteVideEnNull().
        if ($this->year->pending_payments_limit === '') {
            $this->year->pending_payments_limit = null;
        }

        $this->year->save();

//         foreach(Farmer::all() as $farmer):

//             $quota_farmer = new QuotaFarmer;
//             $plots = 0;

//             foreach($farmer->plot as $plot):
//                 $plots += $plot->area;
//             endforeach;

//             $quota_farmer->quota = $this->year->yield * $plots * 1.05;
//             $quota_farmer->farmer_id = $farmer->id;
//             $quota_farmer->year_id = $this->year->id;

//             $quota_farmer->save();

//         endforeach;
    
        //$this->reset();
        $this->closeModal();

        $this->alert('success', 'Enregistrement reussi.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
            'text' => '',
            'width' => '300',
        ]);

        $this->emit('refreshList');
    }

    /**
     * « Campagne principale » + 2026-09-01 + 2027-08-31 -> « Campagne principale 2026-2027 ».
     * Une campagne qui tient dans une seule année garde une seule année.
     */
    public static function nomDeCampagne(string $type, string $debut, string $fin): string
    {
        $anneeDebut = Carbon::parse($debut)->year;
        $anneeFin = Carbon::parse($fin)->year;

        $annees = $anneeDebut === $anneeFin ? (string) $anneeDebut : $anneeDebut . '-' . $anneeFin;

        return trim($type) . ' ' . $annees;
    }

    public function render()
    {
        return view('livewire.year.create-year',[
            "speculations"=>Speculation::all()]);
    }
}
