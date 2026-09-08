<?php

namespace App\Http\Livewire\Year;

use App\Services\Purchase\PurchaseListService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;

/**
 * ============================================================================
 *  L'HISTORIQUE DES ACHATS D'UNE CAMPAGNE
 * ============================================================================
 *
 * Le jumeau de Purchase\PurchaseTable, avec UNE différence qui change tout : il
 * est borné à une campagne PRÉCISE, celle que la route lui remet — en pratique
 * une campagne PASSÉE, qu'on vient consulter après coup.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️⚠️ LA CAMPAGNE VIENT DE LA ROUTE, ET DE NULLE PART AILLEURS
 * ----------------------------------------------------------------------------
 *
 * « $this->year » est la seule source. Ni la session, ni la spéculation choisie,
 * ni une campagne « active » ne doivent intervenir.
 *
 * Se tromper de campagne ne produit AUCUNE erreur : l'écran s'affiche, les
 * chiffres sont plausibles, ils décrivent simplement une autre année. Le dépôt a
 * déjà connu ce défaut ailleurs, et il a fallu un correctif dédié.
 *
 * ----------------------------------------------------------------------------
 *  🐞 CE QUE CETTE RÉÉCRITURE A CORRIGÉ
 * ----------------------------------------------------------------------------
 *
 *  1. **PAGE BLANCHE POUR TOUT ADMINISTRATEUR.** query() faisait
 *     « auth()->user()->agribusiness->id » sans garde : un compte ADMIN,
 *     DEVELOPER ou PANELYS n'a pas de coopérative rattachée, d'où un
 *     « Attempt to read property id on null » et une erreur 500. Cet écran était
 *     donc inaccessible à ces profils.
 *
 *  2. **L'ÉCRAN ÉCRIVAIT DANS LA SESSION.** Sa première ligne était :
 *
 *         session()->put('agribusiness_id', auth()->user()->agribusiness_id);
 *
 *     c'est-à-dire qu'AFFICHER une liste REMPLAÇAIT la coopérative consultée par
 *     celle du compte connecté — null pour un administrateur. Or c'est cette même
 *     valeur que l'extraction relit pour se borner : ouvrir cet écran élargissait
 *     silencieusement le périmètre du fichier qu'on lançait ensuite.
 *
 *  3. **Un calcul de campagne mort, mais piégeux.** query() déduisait une
 *     campagne de la spéculation (sans même filtrer sur « state »), puis
 *     l'écrasait aussitôt par celle de la route. Supprimer la ligne d'écrasement
 *     en croyant retirer un doublon aurait fait basculer l'écran sur une autre
 *     année.
 *
 *  4. **Huit méthodes quasi identiques**, chacune reposant la condition de
 *     campagne à sa façon — tantôt le paramètre reçu, tantôt « $this->year->id ».
 *     Deux sources pour une même donnée, c'est une divergence qui attend.
 */
class PurchaseTable extends DataTableComponent
{
    use LivewireAlert;

    /** Le champ de recherche par défaut du socle est masqué : l'écran a le sien. */
    public bool $showSearch = false;

    protected int $defaultPerPage = 25;

    protected array $computableProperties = ['search'];

    protected $listeners = [
        'refreshList' => '$refresh',
        'applyAdvancedFilters' => 'applyAdvancedFilters',
        'resetAdvancedFilters' => 'resetAdvancedFilters',
        'resetPurchaseTable' => 'resetTable',
        'triggerExport' => 'exportSelected',
    ];

    /**
     * ⚠️ LA CAMPAGNE CONSULTÉE. Remise par la route. Source unique.
     *
     * @var \App\Models\Year
     */
    public $year;

    /** La coopérative consultée, quand l'écran en désigne une. */
    public $agribusiness_id;

    public $selectedTypePurchase = 'TOUT';

    public $startDate;
    public $endDate;
    public $searchText;

    /** Les critères du panneau « recherche multicritère ». */
    public $advancedFilters = [];

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [];

    /**
     * ⚠️ NOM DE TABLE EXPLICITE. Le socle nomme « table » par défaut ; toutes les
     * listes de l'application partageraient alors la même clé de session pour
     * « lignes par page ».
     */
    protected string $tableName = 'year_purchases';

    /** @var PurchaseListService|null */
    private $service = null;

    // ------------------------------------------------------------------------
    // LES ACTIONS DE L'ÉCRAN
    // ------------------------------------------------------------------------

    public function applyAdvancedFilters($filters)
    {
        $this->advancedFilters = $filters;
        $this->setPage(1);
    }

    public function resetAdvancedFilters()
    {
        $this->advancedFilters = [];
        $this->searchText = null;
        $this->setPage(1);
    }

    public function resetTable()
    {
        $this->advancedFilters = [];
        $this->selectedTypePurchase = 'TOUT';
        $this->startDate = null;
        $this->endDate = null;
        $this->searchText = null;
        $this->setPage(1);
    }

    /**
     * Ouvre la fenêtre d'extraction, en lui remettant TOUT ce qui décrit l'écran.
     *
     * ⚠️ « year_id » EST LA CLÉ LA PLUS IMPORTANTE DE CETTE LISTE. C'est elle qui
     * garantit que le fichier porte sur la campagne consultée, et non sur celle en
     * cours. Elle vient de la route, jamais de la session.
     */
    public function exportSelected()
    {
        $this->emit('openModal', 'year.purchase-excel', [
            'queryPurchase' => [
                'userId' => auth()->id(),
                'year_id' => $this->year->id,
                'agribusiness_id' => $this->cooperativeConsultee(),
                'purchase_type' => $this->selectedTypePurchase,
                'search' => $this->searchText,
                'advanced_filters' => $this->advancedFilters,
            ],
        ]);
    }

    // ------------------------------------------------------------------------
    // LES COLONNES
    // ------------------------------------------------------------------------

    public function columns(): array
    {
        return [
            Column::make('Reférence', 'reference')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.reference', compact('row'));
                }),

            Column::make('Date', 'created_at')
                ->format(function ($value, $column, $row) {
                    return date('d-m-Y', strtotime($row->created_at));
                }),

            Column::make('Quantité achetée (Kg)/ spéculation', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.quantity', compact('row'));
                })->addClass('text-center'),

            Column::make("Type d'achat/statut", 'origin')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.origin', compact('row'));
                }),

            Column::make('Montant (FCFA)', 'id')
                ->format(function ($value, $column, $row) {
                    return format_amount($row->purchaseItems->sum('amount'));
                }),

            Column::make('Montant réglé : carte / espèce (FCFA)', 'amount_push')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.amount', compact('row'));
                }),

            /**
             * L'argent est-il arrive chez le producteur ?
             *
             * Placee juste apres le montant regle, parce que c'est la question qui
             * suit immediatement « combien ». La regle vit dans le modele ; l'etat
             * lui-meme est rapproche en une seule sous-requete par
             * PurchaseListService, jamais ligne par ligne.
             *
             * Non triable a dessein : « etat_versement » est un alias de
             * sous-requete, pas une colonne de la table.
             */
            Column::make('Etat', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.etat', compact('row'));
                }),

            Column::make('Producteur', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.fullname', compact('row'));
                })
                ->asHtml(),

            Column::make('Délégué', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.fullnameDelegue', compact('row'));
                }),

            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    if (! Gate::check('ACHAT DETAIL')) {
                        return null;
                    }

                    $nameTwo = 'Consulter';
                    $linkTwo = route('backend.purchases.show', ['purchase' => $value]);
                    $nameFive = 'Imprimer';
                    $linkFive = 'year.purchase-print';

                    return view(
                        'backend.purchase.actions',
                        compact('nameTwo', 'linkTwo', 'nameFive', 'linkFive', 'row')
                    );
                }),
        ];
    }

    // ------------------------------------------------------------------------
    // LA REQUÊTE
    // ------------------------------------------------------------------------

    /**
     * Les achats de la campagne consultée.
     *
     * ⚠️ CETTE MÉTHODE NE DOIT RIEN MODIFIER. L'ancienne version écrivait dans la
     * SESSION dès sa première ligne, alors qu'elle est appelée plusieurs fois par
     * rendu. Une méthode de lecture qui modifie l'état partagé de l'application
     * produit des effets que personne ne sait reproduire — ici, un élargissement
     * silencieux du périmètre de l'extraction lancée ensuite.
     */
    public function query(): Builder
    {
        return $this->service()->query([
            'search' => $this->searchText,
            'purchase_type' => $this->selectedTypePurchase,
            'advanced_filters' => $this->advancedFilters,
            'start_date' => $this->startDate,
            'end_date' => $this->endDate,
        ]);
    }

    /**
     * La coopérative consultée, ou null.
     *
     * ⚠️ Contrairement à l'écran des achats de la campagne en cours, celui-ci ne
     * lit PAS la session : la coopérative lui est remise par la route, comme la
     * campagne. C'est ce qui l'empêche d'hériter d'un périmètre laissé par un
     * autre écran.
     */
    private function cooperativeConsultee()
    {
        return $this->agribusiness_id ?: null;
    }

    /**
     * Le service, mémorisé : query() est appelée plusieurs fois par rendu.
     *
     * ⚠️ LE QUATRIÈME ARGUMENT EST LA CAMPAGNE, ET IL EST LE POINT SENSIBLE DE
     * TOUT CET ÉCRAN. Le retirer ferait basculer la liste sur la campagne déduite
     * de la spéculation — donc, en pratique, sur la campagne EN COURS — sans la
     * moindre erreur visible.
     */
    private function service(): PurchaseListService
    {
        if ($this->service === null) {
            $this->service = new PurchaseListService(
                auth()->user(),
                $this->cooperativeConsultee(),
                session()->get('speculation_id'),
                $this->year->id
            );
        }

        return $this->service;
    }

    // ------------------------------------------------------------------------
    // LE TRI DES EN-TÊTES
    // ------------------------------------------------------------------------

    /**
     * 🐞 SANS CETTE MÉTHODE, CLIQUER UN EN-TÊTE NE FAIT RIEN.
     *
     * La requête du service se termine par « orderByDesc(created_at), orderBy(id) »
     * et le socle AJOUTE ensuite le tri demandé. Comme l'identifiant est unique,
     * il n'y a jamais d'ex æquo à départager : le tri de l'utilisateur n'a aucun
     * effet visible.
     *
     * On inverse : le tri demandé d'abord, le reste en départage — reposé
     * INCONDITIONNELLEMENT, faute de quoi un champ inconnu laisserait une requête
     * paginée sans aucun ORDER BY, donc des lignes qui sautent d'une page à
     * l'autre.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function applySorting($query)
    {
        if (! count($this->sorts)) {
            return $query;
        }

        $query->reorder();

        $departage = 'desc';

        foreach ($this->sorts as $field => $direction) {
            if (! in_array($direction, ['asc', 'desc'], true)) {
                $direction = 'desc';
            }

            $column = $this->getColumn($field);

            if (is_null($column)) {
                continue;
            }

            if ($column->hasSortCallback()) {
                $query = app()->call($column->getSortCallback(), ['query' => $query, 'direction' => $direction]);
            } else {
                $query->orderBy($field, $direction);
            }

            $departage = $direction;
        }

        return $query
            ->orderBy('purchases.created_at', $departage)
            ->orderBy('purchases.id', $departage);
    }
}
