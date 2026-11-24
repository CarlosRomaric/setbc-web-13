<?php

namespace App\Http\Livewire\Year;

use App\Models\Year;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;
use App\Jobs\RecalculerQuotasCampagneJob;

class EditYear extends ModalComponent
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
        'year.price' => 'required|numeric|min:500',
        'year.yield' => 'required|numeric|min:1',
        // ⚠️ DEUX FORMATS COEXISTENT EN PRODUCTION dans years.year :
        //   - une date complète (« 2024-10-01 ») pour les campagnes jusqu'en 2025 ;
        //   - une année seule (« 2027 ») depuis qu'elles sont créées dans Nova,
        //     dont le champ « Année » est un texte.
        // L'ancienne règle « date » refusait « 2027 » : aucune campagne récente
        // ne pouvait être enregistrée par cette modale. On accepte les deux.
        'year.year' => ['required', 'regex:/^\d{4}(-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01]))?$/'],
        'year.min_weight' => 'required|numeric|max:year.max_weight',
        'year.max_weight' => 'required|numeric',
        'year.tare' => 'required|numeric|min:1',
        'year.push_percent' => 'required|numeric|min:1|max:100',
        // ⚠️ Livewire 2 n'enregistre que les propriétés du modèle qui ont une règle :
        // sans cette ligne, la valeur saisie serait ignorée sans erreur.
        // Vide = pas de limite. Voir aussi limiteVideEnNull().
        'year.pending_payments_limit' => 'nullable|integer|min:0',
    ];

    /**
     * ⚠️ LE DROIT EST VÉRIFIÉ ICI, PAS SEULEMENT SUR LE BOUTON « MODIFIER ».
     *
     * Une modale LivewireUI s'ouvre depuis n'importe quelle page du back-office
     * par Livewire.emit('openModal', 'year.edit-year', {year: …}) : masquer le
     * bouton ne protège de rien. Sans ce contrôle, un compte sans aucune
     * permission changeait le prix bord champ d'une campagne en cours
     * (reproduit en recette locale le 2026-11-24).
     */
    public function mount(Year $year)
    {
        $this->authorize('CAMPAGNE EDITION');

        $this->year = $year;
    }

	public function getListeners()
    {
    	return [
        	'denied',
    	  	'dismissed'
    	];
	}

    /**
     * Réponse « Oui » à la confirmation. C'est une méthode PUBLIQUE, donc
     * appelable directement depuis le navigateur sans passer par update() :
     * on y refait le contrôle du droit ET la validation avant d'écrire.
     */
    public function denied()
    {
        $this->authorize('CAMPAGNE EDITION');
        $this->valider();

        $this->save();
    }

    public function cancelled() 
    {
        
    }

    /**
     * protected : Livewire ne laisse pas le navigateur appeler une méthode non
     * publique. On n'arrive ici que par denied(), après droit et validation.
     */
	protected function save(){

        $this->limiteVideEnNull();
        $this->year->update();

        /*
         * ⚠️ RECALCUL DES QUOTAS PRODUCTEURS : DÉSACTIVÉ (2026-11).
         *
         * Pourquoi : depuis 2023 plus aucune campagne n'a de quota (rendements
         * à 999 / 9 999 / 99 999 pour ne bloquer personne), et l'ancienne
         * boucle sur Farmer::all() (1,15 M producteurs, 1 requête + 1 INSERT
         * chacun) n'allait jamais au bout : la modale plantait après avoir
         * effacé les quotas.
         *
         * Pour le réactiver, décommenter la ligne ci-dessous. Le calcul est
         * fait en 2 requêtes SQL (voir App\Actions\RecalculerQuotasCampagne),
         * dans une file d'attente : la modale n'attend pas.
         * Penser à ne le déclencher que si le rendement change :
         *   if ($this->year->wasChanged('yield')) { ... }
         */
        // RecalculerQuotasCampagneJob::dispatch((string) $this->year->id);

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
        // Revérifié à chaque requête : entre l'ouverture et le clic, le
        // composant a fait un aller-retour par le navigateur.
        $this->authorize('CAMPAGNE EDITION');

        $this->valider();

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

    /** Règles qui dépendent des valeurs saisies, puis validation. */
    /**
     * ⚠️ Un champ vidé arrive du navigateur en chaîne vide « ». SQL Server la
     * convertit en 0 dans une colonne INT : la campagne passerait de « pas de
     * limite » à « aucun paiement en attente autorisé », et bloquerait tout le
     * terrain. Vide veut dire NULL, explicitement.
     */
    private function limiteVideEnNull(): void
    {
        if ($this->year->pending_payments_limit === '') {
            $this->year->pending_payments_limit = null;
        }
    }

    private function valider(): void
    {
        $this->year->price = (string) $this->year->price;

    	$this->rules['year.min_weight']='required|numeric|min:1|max:'.$this->year->max_weight;
    	$this->rules['year.year_end_at']='required|date|after:'.$this->year->year_start_at.'|before:'.date('Y-m-d',strtotime($this->year->year_start_at.' + 1 year'));
    	$this->rules['year.year_start_at']='required|date|before:'.$this->year->year_end_at;

        $this->validate();
    }

    public function render()
    {
        return view('livewire.year.edit-year');
    }

}
