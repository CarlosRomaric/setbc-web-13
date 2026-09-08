<?php

namespace App\Http\Livewire\Purchase;

use App\Services\Purchase\PurchaseListService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;

/**
 * ============================================================================
 *  L'ÉCRAN « HISTORIQUE DES ACHATS »
 * ============================================================================
 *
 * Ce composant ne s'occupe plus que de l'ÉCRAN : les colonnes, le rendu des
 * cellules, le tri des en-têtes et les filtres que l'utilisateur manipule.
 *
 * **Quels achats il a le droit de voir** est une question métier, et elle vit
 * désormais dans App\Services\Purchase\PurchaseListService. Trois raisons
 * concrètes, pas théoriques :
 *
 *  1. **L'export refaisait sa propre requête**, à la main, dans un service à
 *     part — et il s'en était éloigné au point de ne plus appliquer le même
 *     cloisonnement que l'écran. Une source de vérité unique supprime ce risque.
 *
 *  2. **On ne pouvait pas tester une règle sans monter Livewire**, donc une
 *     session, donc une vue, donc Redis. Voir PurchaseTableScopeTest.
 *
 *  3. **Les règles étaient illisibles** : huit méthodes quasi identiques de
 *     trente lignes chacune, où seul le « where » changeait.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ CE QUE LE COMPOSANT DOIT ENCORE FAIRE, ET LUI SEUL
 * ----------------------------------------------------------------------------
 *
 * C'est ici — et nulle part plus bas — qu'on lit la SESSION et l'UTILISATEUR
 * CONNECTÉ, pour les remettre au service. Un job de queue n'a ni l'une ni
 * l'autre : c'est exactement l'erreur que commettait l'ancien export, dont le
 * périmètre s'évaporait silencieusement une fois en file d'attente.
 */
class PurchaseTable extends DataTableComponent
{
    use LivewireAlert;

    /** Le champ de recherche par défaut du socle est masqué : l'écran a le sien. */
    public bool $showSearch = false;

    protected int $defaultPerPage = 25;

    protected array $computableProperties = ['search'];

    /**
     * Le sélecteur « type d'achat » de l'écran.
     *
     * ⚠️ Valeur initiale posée ICI, et non dans un constructeur. L'ancienne
     * version redéfinissait __construct() pour cela : un composant Livewire est
     * instancié par le socle avec son identifiant, et intercepter son
     * constructeur pour poser une valeur par défaut est une source d'ennuis
     * gratuite.
     */
    public $selectedTypePurchase = 'TOUT';

    /** La coopérative consultée, quand l'écran en désigne une (paramètre d'URL). */
    public $agribusiness_id;

    public $year_id;
    public $year;

    /** Les critères du panneau « recherche multicritère ». */
    public array $advancedFilters = [];

    protected $queryString = [
        'agribusiness_id' => ['except' => ''],
    ];

    protected $listeners = [
        'refreshList' => 'query',
        'getTypePurchase' => 'getTypePurchase',
        'applyAdvancedFilters' => 'applyAdvancedFilters',
        'resetAdvancedFilters' => 'resetAdvancedFilters',
        'resetPurchaseTable' => 'resetTable',
        'triggerExport' => 'exportSelected',
    ];

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [];

    /**
     * ⚠️ NOM DE TABLE EXPLICITE, ET CE N'EST PAS COSMÉTIQUE. Le socle nomme
     * « table » par défaut ; toutes les listes de l'application partageraient
     * alors la même clé de session pour « lignes par page ».
     */
    protected string $tableName = 'purchases';

    /**
     * Le service, construit une seule fois par rendu.
     *
     * @var PurchaseListService|null
     */
    private $service = null;

    // ------------------------------------------------------------------------
    // LES ACTIONS DE L'ÉCRAN
    // ------------------------------------------------------------------------

    public function getTypePurchase($value)
    {
        $this->selectedTypePurchase = $value;
        $this->setPage(1);
    }

    public function applyAdvancedFilters($filters)
    {
        $this->advancedFilters = $filters;
        $this->setPage(1);
    }

    public function resetAdvancedFilters()
    {
        $this->advancedFilters = [];
        $this->setPage(1);
        $this->resetSearch();
    }

    /**
     * Remet l'écran à son état d'origine.
     *
     * 🐞 LA RECHERCHE N'ÉTAIT PAS RÉELLEMENT EFFACÉE. Les deux méthodes de remise
     * à zéro écrivaient « $this->search = null », puis « $this->fill(['search'
     * => '']) ». Or ce composant n'a AUCUNE propriété « search » : le terme saisi
     * vit dans « $this->filters['search'] ». Ces deux lignes créaient donc une
     * propriété dynamique dans le vide, et le filtre restait actif après un clic
     * sur « réinitialiser ».
     *
     * resetSearch(), fournie par le socle, vise la bonne case.
     */
    public function resetTable()
    {
        $this->advancedFilters = [];
        $this->selectedTypePurchase = 'TOUT';
        $this->setPage(1);
        $this->resetSearch();
    }

    /**
     * Ouvre la fenêtre d'extraction, en lui remettant TOUT ce qui décrit l'écran.
     *
     * ⚠️ CETTE LISTE EST LE CONTRAT DE L'EXPORT. Le fichier doit contenir ce que
     * l'utilisateur a sous les yeux : même coopérative, même campagne, même type
     * d'achat, même recherche, mêmes filtres avancés.
     *
     * L'ancienne version transmettait déjà « agribusiness_id » et
     * « purchase_type »… que le service d'export ne lisait jamais, préférant une
     * session absente en worker. D'où un fichier qui débordait le périmètre
     * demandé. Ne pas retirer de clé d'ici sans lire PurchaseExportScopeTest.
     */
    public function exportSelected()
    {
        $this->emit('openModal', 'purchase.purchase-excel', [
            'queryPurchase' => [
                'userId' => auth()->id(),
                'agribusiness_id' => $this->cooperativeConsultee(),
                'speculation_id' => session()->get('speculation_id'),
                'purchase_type' => $this->selectedTypePurchase,
                'search' => $this->getFilter('search'),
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

            Column::make('Date de paiement', 'created_at')
                ->format(function ($value, $column, $row) {
                    return (! empty($row->date_paiement)) ? date('d-m-Y', strtotime($row->created_at)) : 'N/A';
                }),

            Column::make('Quantité achetée (Kg)/ spéculation', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.quantity', compact('row'));
                })->addClass('text-center'),

            Column::make("Statut/Type d'achat", 'origin')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.origin', compact('row'));
                }),

            Column::make('Montant (FCFA)', 'id')
                ->format(function ($value, $column, $row) {
                    return format_amount($this->montantAffiche($row));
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

            Column::make('Producteur/Contact', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.fullname', compact('row'));
                })
                ->asHtml(),

            Column::make('Délégué/Contact', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.fullnameDelegue', compact('row'));
                }),

            Column::make("Date d'échéance", 'id')
                ->format(function ($value, $column, $row) {
                    /**
                     *  ICI VIVAIT UNE REQUÊTE PAR LIGNE AFFICHÉE.
                     *
                     * L'ancien code testait « $row->depotventes » — donc la
                     * relation était DÉJÀ CHARGÉE — puis allait quand même
                     * rechercher la même ligne en base :
                     *
                     *     Depotvente::where('purchase_id', $row->id)->first();
                     *
                     * Soit vingt-cinq requêtes inutiles par page. La relation
                     * préchargée répond sans toucher à la base.
                     */
                    $depotVente = $row->depotventes->first();

                    return $depotVente ? date('d-m-Y', strtotime($depotVente->due_date)) : '';
                }),

            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    $nameTwo = '';
                    $linkTwo = '';
                    $nameSix = '';
                    $linkSix = '';

                    if (Gate::check('ACHAT DETAIL')) {
                        $nameTwo = 'Consulter';
                        $linkTwo = route('backend.purchases.show', ['purchase' => $value]);
                    }

                    if (Gate::check('BOUTTON RECLAMATION ACHAT')) {
                        $nameSix = 'Reclamation';
                        $linkSix = "Livewire.emit('openModal', 'reclamation.reclamation-component', { purchaseId: '" . $row->id . "' })";
                    }

                    return view('backend.purchase.actions', compact('nameTwo', 'linkTwo', 'row', 'nameSix', 'linkSix'));
                }),
        ];
    }

    /**
     * Le montant total montré dans la colonne « Montant ».
     *
     * Trois sources, dans cet ordre :
     *   1. le total transmis par le mobile, quand il est là — il fait foi ;
     *   2. la somme des sacs pesés, pour les achats antérieurs à ce champ ;
     *   3. Redis, tant que le terminal n'a pas encore synchronisé sa pesée : un
     *      achat existe alors sans aucun sac en base.
     */
    private function montantAffiche($row): float
    {
        if (! is_null($row->total_amount_purchase)) {
            return $row->displayTotalAmount();
        }

        if ($row->purchaseItems->isEmpty()) {
            $redis = app('redis');
            $cle = $row->reference . ':amount';

            return $redis->exists($cle) ? (float) $redis->get($cle) : 0.0;
        }

        return (float) $row->purchaseItems->sum('amount');
    }

    // ------------------------------------------------------------------------
    // LA REQUÊTE
    // ------------------------------------------------------------------------

    /**
     * Les achats visibles.
     *
     * ⚠️ CETTE MÉTHODE NE DOIT RIEN MODIFIER. L'ancienne version écrivait dans
     * « $this->year_id » au passage, alors qu'elle est appelée plusieurs fois par
     * rendu (une fois pour la page, une fois pour le total). Une méthode de
     * lecture qui modifie l'état du composant produit des écarts que personne ne
     * sait reproduire.
     */
    public function query(): Builder
    {
        return $this->service()->query([
            'search' => $this->getFilter('search'),
            'purchase_type' => $this->selectedTypePurchase,
            'advanced_filters' => $this->advancedFilters,
        ]);
    }

    /**
     * La coopérative consultée : le paramètre d'URL d'abord, la session ensuite.
     *
     * L'ordre compte. Arriver sur l'écran depuis la fiche d'une coopérative pose
     * l'identifiant dans l'URL, et il doit primer sur ce qu'une visite précédente
     * a laissé en session.
     */
    private function cooperativeConsultee()
    {
        return ! empty($this->agribusiness_id)
            ? $this->agribusiness_id
            : session()->get('agribusiness_id');
    }

    /** Le service, mémorisé : query() est appelée plusieurs fois par rendu. */
    private function service(): PurchaseListService
    {
        if ($this->service === null) {
            $this->service = new PurchaseListService(
                auth()->user(),
                $this->cooperativeConsultee(),
                session()->get('speculation_id')
            );
        }

        return $this->service;
    }

    // ------------------------------------------------------------------------
    // LE TRI DES EN-TÊTES
    // ------------------------------------------------------------------------

    /**
     * ============================================================================
     *  LE TRI CHOISI PAR L'UTILISATEUR — POURQUOI IL FAUT LE REPOSER SOI-MÊME
     * ============================================================================
     *
     * 🐞 SANS CETTE MÉTHODE, CLIQUER UN EN-TÊTE NE FAIT RIEN. Pas d'erreur, pas de
     * message : les lignes ne bougent simplement pas.
     *
     * La raison tient à l'ordre des opérations. La requête du service se termine
     * par « orderByDesc(created_at), orderBy(id) », et le socle AJOUTE ensuite le
     * tri demandé. La base reçoit donc :
     *
     *     ORDER BY purchases.created_at DESC, purchases.id ASC, reference ASC
     *
     * Le dernier critère ne départage que les ex æquo des précédents. Or
     * l'identifiant est UNIQUE : il n'y a jamais d'ex æquo, et le tri demandé
     * n'a donc strictement aucun effet.
     *
     * On inverse : le tri de l'utilisateur d'abord, puis « created_at » et
     * l'identifiant pour DÉPARTAGER. Ce départage est remis
     * INCONDITIONNELLEMENT — si un champ de tri ne correspond à aucune colonne
     * (le socle l'ignore alors en silence), on aurait sinon une requête paginée
     * SANS aucun ORDER BY, c'est-à-dire des lignes qui sautent d'une page à
     * l'autre.
     *
     * ⚠️ Le tri reste ici, et non dans le service : c'est une mécanique du socle
     * rappasoft (« $this->sorts », « getColumn() »), donc une affaire d'écran.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function applySorting($query)
    {
        // Aucun tri demandé : celui de la requête de base fait très bien l'affaire.
        if (! count($this->sorts)) {
            return $query;
        }

        // reorder() sans argument retire TOUS les ORDER BY déjà posés.
        $query->reorder();

        $departage = 'desc';

        foreach ($this->sorts as $field => $direction) {
            // La direction vient de l'URL : elle peut être n'importe quoi.
            if (! in_array($direction, ['asc', 'desc'], true)) {
                $direction = 'desc';
            }

            $column = $this->getColumn($field);

            // Champ inconnu : on l'ignore, comme le fait le socle. Surtout ne pas
            // le passer à orderBy() — ce serait un nom de colonne arbitraire
            // envoyé à la base.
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
