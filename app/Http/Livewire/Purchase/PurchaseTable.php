<?php

namespace App\Http\Livewire\Purchase;

use Redis;
use Swift;
use App\Models\User;
use App\Models\Year;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Depotvente;
use App\Models\Speculation;
use App\Models\PurchaseItem;
use App\Models\Agribusiness;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class PurchaseTable extends DataTableComponent
{
    use LivewireAlert;

    //permet de masquer le champ de recherche par defaut
    public bool $showSearch = false;

    protected int $defaultPerPage = 25;

    protected array $computableProperties = ['search'];

    public $selectedTypePurchase;
    public $agribusiness_id;
    public $year_id;
    public $year;
    public $advancedFilters = [];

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


    protected string $tableName = 'purchases';

    public function __construct()
    {
        parent::__construct();
        $this->selectedTypePurchase = 'TOUT';
    }

    public function mount()
    {
        // Read agribusiness_id from query parameter if present
        if (request()->has('agribusiness_id')) {
            $this->agribusiness_id = request()->get('agribusiness_id');
        }
    }



    public function getTypePurchase($value)
    {
        $this->selectedTypePurchase = $value;
        $this->setPage(1);
    }

    public function applyAdvancedFilters($filters)
    {
        // Stocker les filtres dans une propriété pour les utiliser dans la requête
        $this->advancedFilters = $filters;
        $this->setPage(1);
    }

    public function resetAdvancedFilters()
    {
        $this->advancedFilters = [];
        $this->setPage(1);
        // Réinitialiser d'autres propriétés potentiellement affectées par les filtres
        $this->search = null;
    }

    public function resetTable()
    {
        // Réinitialiser tous les filtres et revenir à l'état d'origine
        $this->advancedFilters = [];
        $this->selectedTypePurchase = 'TOUT'; // Valeur par défaut
        $this->setPage(1);
        $this->search = null;

        // Réinitialiser la recherche et forcer le rafraîchissement
        $this->fill(['search' => '']);
    }

    public function exportSelected()
    {
        $queryPurchase = [
            'userId' => auth()->user()->id,
            'year_id' => $this->year_id,
            'purchase_type' => $this->selectedTypePurchase,
            'user_id' => auth()->user()->id,
        ];


        // Prioritize query parameter over session
        $agribusiness_id = !empty($this->agribusiness_id) ? $this->agribusiness_id : session()->get('agribusiness_id');
        if (!is_null($agribusiness_id)) {
            $queryPurchase['agribusiness_id'] = $agribusiness_id;
        }

        $this->emit('openModal', 'purchase.purchase-excel', ['queryPurchase' => $queryPurchase]);
    }

    public function destroySelected()
    {
        if ($this->selectedKeys() < 1) {
            $this->alert('success', 'Sélectionnez les lignes à supprimer.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);
        } else {
            DB::table($this->tableName)
                ->whereIn('id', $this->selectedKeys())
                ->delete();
        }

        $this->resetAll();
    }

    public function columns(): array
    {
        return [
            Column::make('Reférence', 'reference')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.reference', compact('row'));
                }),
            Column::make('Date de paiement', 'created_at')
                ->format(function ($value, $column, $row) {
                    return (!empty($row->date_paiement)) ? date('d-m-Y', strtotime($row->created_at)) : 'N/A';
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
                    // Le montant total tel que le mobile l'a transmis fait foi quand
                    // il est là (voir Purchase::displayTotalAmount()). Les achats
                    // antérieurs au champ retombent sur la somme des sacs — et sur
                    // Redis tant que le terminal n'a pas synchronisé sa pesée.
                    if (! is_null($row->total_amount_purchase)) {
                        return format_amount($row->displayTotalAmount());
                    }

                    if ($row->purchaseItems->isEmpty()) {
                        // Get the Redis instance
                        $redis = app('redis');

                        // Check if the Redis key exists
                        $redisKey = $row->reference . ':amount';
                        if ($redis->exists($redisKey)) {
                            return format_amount($redis->get($redisKey));
                        } else {
                            return format_amount(0);
                        }
                    } else {
                        return format_amount($row->purchaseItems->reduce(function ($total, $item) {
                            return $total + $item->amount;
                        }, 0));
                    }
                }),

            Column::make('Montant réglé : carte / espèce (FCFA)', 'amount_push')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.amount', compact('row'));
                }),
            Column::make('Producteur', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.purchase.fullname', compact('row'));
                })
                ->asHtml(),
            Column::make('Délégué', 'id')
                ->format(function ($value, $column, $row) {
                    //return $row->user ? "{$row->user->lastname} {$row->user->firstname}" : "";
                    return view('backend.purchase.fullnameDelegue', compact('row'));
                }),
            Column::make('Date d\'échéance', 'id')
                ->format(function ($value, $column, $row) {
                    if (!empty($row->depotventes->toArray())) {
                        $depotvente = Depotvente::where('purchase_id', $row->id)->first();
                        return date('d-m-Y', strtotime($depotvente->due_date));
                    } else {
                        return "";
                    }
                }),
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "";
                    $linkTwo = "";
                    $nameThree = "";
                    $linkThree = "";
                    $nameSix = "";
                    $linkSix = "";
                    if (Gate::check('ACHAT DETAIL')) {

                        $nameTwo = "Consulter";
                        $linkTwo = route('backend.purchases.show', ['purchase' => $value]);

                    }
                    if(Gate::check('BOUTTON RECLAMATION ACHAT'))
                    {
                            $nameSix = "Reclamation";
                            $linkSix = "Livewire.emit('openModal', 'reclamation.reclamation-component', { purchaseId: '" . $row->id . "' })";
                    }

                     return view('backend.purchase.actions', compact('nameTwo', 'linkTwo', 'row', 'nameSix', 'linkSix'));

                })
        ];
    }



    public function query(): Builder
    {
        $user_type = auth()->user()->type;
        // Prioritize query parameter, then session, then user's agribusiness
        if (!empty($this->agribusiness_id)) {
            $agribusiness_id = $this->agribusiness_id;
        } elseif (in_array($user_type, ['DELEGATION', 'CONSEIL', 'AUTRES'])) {
            $agribusiness_id = session()->get('agribusiness_id');
        } elseif (!in_array($user_type, ['ADMIN', 'DEVELOPER', 'PANELYS'])) {
            $agribusiness_id = auth()->user()->agribusiness->id;
        } else {
            $agribusiness_id = session()->get('agribusiness_id');
        }

        $speculation_id = session()->get('speculation_id');
        if (is_null($speculation_id)) {
            $speculation_id = Speculation::first()->id;
        }

        $year_purchase_id = session()->get('year_purchase_id');
        if ($speculation_id !== 'tout') {
            // Année active de la spéculation sélectionnée ; null si aucune campagne active.
            $activeYear = Year::where('speculation_id', $speculation_id)->where('state', 1)->first();
            $this->year_id = $activeYear ? $activeYear->id : null;
        } else {
            // « TOUT » → toutes les campagnes actives, toutes spéculations confondues.
            $this->year_id = Year::where('state', 1)->pluck('id')->toArray();
        }


        $year_id = $this->year_id;
        if (auth()->user()->type == "DELEGATION") {
            return $this->handleDelegationType($year_purchase_id);
        }

        if (auth()->user()->type == "CONSEIL") {
            return $this->handleConseilType();
        }

        if (isset($year_purchase_id) && !is_null($year_purchase_id) && auth()->user()->isAdmin()) {
            return $this->handleAdminWithYearPurchase($year_purchase_id, $agribusiness_id);
        }

        if (isset($year_id) && !is_null($year_id) && auth()->user()->isAdmin()) {
            return $this->handleAdminWithYear($year_id);
        }

        if (isset($agribusiness_id) && !is_null($agribusiness_id)) {
            //access cooperative
            return $this->handleAgribusiness($agribusiness_id);
        }

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            return $this->handleAdminDeveloperAgent();
        }

        if (isset($year_purchase_id) && !is_null($year_purchase_id)) {

            return $this->handleUserWithYearPurchase($year_purchase_id);
        }

        return $this->defaultPurchaseQuery();
    }

    /**
     * Restreint la requête aux campagnes correspondant à la spéculation sélectionnée.
     * Source de vérité unique : $this->year_id, calculé dans query() depuis la spéculation.
     *  - tableau  → « TOUT » : toutes les campagnes actives ;
     *  - scalaire → campagne active de la spéculation ;
     *  - null     → spéculation sans campagne active → aucun achat.
     */
    private function applyYearScope($query)
    {
        if (is_array($this->year_id)) {
            $query->whereIn('purchases.year_id', $this->year_id);
        } elseif (!is_null($this->year_id)) {
            $query->where('purchases.year_id', $this->year_id);
        } else {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    private function handleDelegationType($year_purchase_id): Builder
    {
        $purchases = Purchase::select([
                'purchases.id',
                'purchases.reference',
                'purchases.type',
                'purchases.origin',
                'purchases.status',
                'purchases.certifications',
                'purchases.amount_push',
                // Requise par la colonne « Montant réglé » : c'est elle qui porte la
                // part espèces, sur un achat Mobile Money comme sur un achat direct.
                'purchases.cash_amount',
                'purchases.gateway',
                'purchases.mobile_money_phone',
                'purchases.deposit_amount',
                'purchases.total_amount_purchase',
                'purchases.created_at',
                'purchases.date_paiement',
                'purchases.year_id',
                'purchases.user_id',
                'purchases.farmer_id',
                'purchases.reference_synchro'
            ])
            ->with([
                'user:id,firstname,lastname,phone',
                'farmer:id,firstname,lastname,phone',
                'year:id,name,speculation_id',
                'year.speculation:id,speculation_name',
                'purchaseItems:id,purchase_id,weight,amount,code',
                'depotventes:id,purchase_id,due_date' // Add depotventes to avoid additional queries
            ])
            ->orderByDesc('created_at');

        $this->applyYearScope($purchases);

        // If agribusiness_id is specified (from query param), filter by it instead of showing all delegation
        if (!empty($this->agribusiness_id)) {
            $purchases->whereHas('user', function ($query) {
                $query->where('agribusiness_id', $this->agribusiness_id);
            });
        } else {
            $purchases->whereHas('user', function ($query) {
                $query->whereHas('agribusiness', function ($query) {
                    $query->where('delegation_id', '=', auth()->user()->delegation_id);
                });
            });
        }

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function handleConseilType(): Builder
    {
        $purchases = Purchase::select([
                'purchases.id',
                'purchases.reference',
                'purchases.type',
                'purchases.origin',
                'purchases.status',
                'purchases.certifications',
                'purchases.amount_push',
                'purchases.cash_amount',
                'purchases.gateway',
                'purchases.mobile_money_phone',
                'purchases.deposit_amount',
                'purchases.total_amount_purchase',
                'purchases.created_at',
                'purchases.date_paiement',
                'purchases.year_id',
                'purchases.user_id',
                'purchases.farmer_id',
                'purchases.reference_synchro'
            ])
            ->with([
                'user:id,firstname,lastname,phone',
                'farmer:id,firstname,lastname,phone',
                'year:id,name,speculation_id',
                'year.speculation:id,speculation_name',
                'purchaseItems:id,purchase_id,weight,amount,code',
                'depotventes:id,purchase_id,due_date'
            ])
            ->orderByDesc('created_at');

        // Prioritize query parameter over session
        $agribusiness_id = !empty($this->agribusiness_id) ? $this->agribusiness_id : session()->get('agribusiness_id');
        if (!is_null($agribusiness_id)) {
            $purchases->whereHas('user', function ($q) use ($agribusiness_id) {
                $q->where('agribusiness_id', $agribusiness_id);
            });
        }

        $this->applyYearScope($purchases);

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }
    private function handleAdminWithYearPurchase($year_purchase_id, $agribusiness_id): Builder
    {
        $users = User::select('id')->where('agribusiness_id', $agribusiness_id)->pluck('id')->toArray();

        $purchases = Purchase::select([
                'purchases.id',
                'purchases.reference',
                'purchases.type',
                'purchases.origin',
                'purchases.status',
                'purchases.certifications',
                'purchases.amount_push',
                'purchases.cash_amount',
                'purchases.gateway',
                'purchases.mobile_money_phone',
                'purchases.deposit_amount',
                'purchases.total_amount_purchase',
                'purchases.created_at',
                'purchases.date_paiement',
                'purchases.year_id',
                'purchases.user_id',
                'purchases.farmer_id',
                'purchases.reference_synchro'
            ])
            ->whereIn('user_id', $users)
            ->orderByDesc('created_at')
            ->with([
                'user:id,firstname,lastname,phone',
                'farmer:id,firstname,lastname,phone',
                'year:id,name,speculation_id',
                'year.speculation:id,speculation_name',
                'purchaseItems:id,purchase_id,weight,amount,code',
                'depotventes:id,purchase_id,due_date'
            ]);

        $this->applyYearScope($purchases);

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }


    private function handleAdminWithYear($year_id): Builder
    {
        // Prioritize query parameter over session
        $agribusiness_id = !empty($this->agribusiness_id) ? $this->agribusiness_id : session()->get('agribusiness_id');

        $users = User::select('id')
                     ->where('agribusiness_id', $agribusiness_id)
                     ->where('type', 'delegue')
                     ->pluck('id')
                     ->toArray();

        $purchases = Purchase::select([
                'purchases.id',
                'purchases.reference',
                'purchases.type',
                'purchases.origin',
                'purchases.status',
                'purchases.certifications',
                'purchases.amount_push',
                // Requise par la colonne « Montant réglé » : c'est elle qui porte la
                // part espèces, sur un achat Mobile Money comme sur un achat direct.
                'purchases.cash_amount',
                'purchases.gateway',
                'purchases.mobile_money_phone',
                'purchases.deposit_amount',
                'purchases.total_amount_purchase',
                'purchases.created_at',
                'purchases.date_paiement',
                'purchases.year_id',
                'purchases.user_id',
                'purchases.farmer_id',
                'purchases.reference_synchro'
            ])
            ->whereIn('user_id', $users)
            ->orderByDesc('created_at')
            ->with([
                'user:id,firstname,lastname,phone',
                'farmer:id,firstname,lastname,phone',
                'year:id,name,speculation_id',
                'year.speculation:id,speculation_name',
                'purchaseItems:id,purchase_id,weight,amount,code',
                'depotventes:id,purchase_id,due_date'
            ]);

        $this->applyYearScope($purchases);

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function handleAgribusiness($agribusiness_id): Builder
    {
        $users = User::select('id')
                     ->where('agribusiness_id', $agribusiness_id)
                     ->where('type', 'delegue')
                     ->pluck('id')
                     ->toArray();

        $purchases = Purchase::select([
                'purchases.id',
                'purchases.reference',
                'purchases.type',
                'purchases.origin',
                'purchases.status',
                'purchases.certifications',
                'purchases.amount_push',
                'purchases.cash_amount',
                'purchases.gateway',
                'purchases.mobile_money_phone',
                'purchases.deposit_amount',
                'purchases.total_amount_purchase',
                'purchases.created_at',
                'purchases.date_paiement',
                'purchases.year_id',
                'purchases.user_id',
                'purchases.farmer_id',
                'purchases.reference_synchro'
            ])
            ->whereIn('user_id', $users)
            ->orderByDesc('created_at')
            ->with([
                'user:id,firstname,lastname,phone',
                'farmer:id,firstname,lastname,phone',
                'year:id,name,speculation_id',
                'year.speculation:id,speculation_name',
                'purchaseItems:id,purchase_id,weight,amount,code',
                'depotventes:id,purchase_id,due_date'
            ]);

        $this->applyYearScope($purchases);

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function handleAdminDeveloperAgent(): Builder
    {
        $purchases = Purchase::select([
                'purchases.id',
                'purchases.reference',
                'purchases.type',
                'purchases.origin',
                'purchases.status',
                'purchases.certifications',
                'purchases.amount_push',
                'purchases.cash_amount',
                'purchases.gateway',
                'purchases.mobile_money_phone',
                'purchases.deposit_amount',
                'purchases.total_amount_purchase',
                'purchases.created_at',
                'purchases.date_paiement',
                'purchases.year_id',
                'purchases.user_id',
                'purchases.farmer_id',
                'purchases.reference_synchro'
            ])
            ->orderByDesc('created_at')
            ->with([
                'user:id,firstname,lastname,phone',
                'farmer:id,firstname,lastname,phone',
                'year:id,name,speculation_id',
                'year.speculation:id,speculation_name',
                'purchaseItems:id,purchase_id,weight,amount,code',
                'depotventes:id,purchase_id,due_date'
            ]);

        $this->applyYearScope($purchases);

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function handleUserWithYearPurchase($year_purchase_id): Builder
    {
        $purchases = Purchase::select([
                'purchases.id',
                'purchases.reference',
                'purchases.type',
                'purchases.origin',
                'purchases.status',
                'purchases.certifications',
                'purchases.amount_push',
                'purchases.cash_amount',
                'purchases.gateway',
                'purchases.mobile_money_phone',
                'purchases.deposit_amount',
                'purchases.total_amount_purchase',
                'purchases.created_at',
                'purchases.date_paiement',
                'purchases.year_id',
                'purchases.user_id',
                'purchases.farmer_id',
                'purchases.reference_synchro'
            ])
            ->orderByDesc('created_at')
            ->with([
                'user:id,firstname,lastname,phone',
                'farmer:id,firstname,lastname,phone',
                'year:id,name,speculation_id',
                'year.speculation:id,speculation_name',
                'purchaseItems:id,purchase_id,weight,amount,code',
                'depotventes:id,purchase_id,due_date'
            ])
            ->whereHas('user.agribusiness', function ($query) {
                $query->where('agribusiness_id', '=', auth()->user()->agribusiness->id);
            });

        $this->applyYearScope($purchases);

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function defaultPurchaseQuery(): Builder
    {
        $purchases = Purchase::select([
                'purchases.id',
                'purchases.reference',
                'purchases.type',
                'purchases.origin',
                'purchases.status',
                'purchases.certifications',
                'purchases.amount_push',
                'purchases.cash_amount',
                'purchases.gateway',
                'purchases.mobile_money_phone',
                'purchases.deposit_amount',
                'purchases.total_amount_purchase',
                'purchases.created_at',
                'purchases.date_paiement',
                'purchases.year_id',
                'purchases.user_id',
                'purchases.farmer_id',
                'purchases.reference_synchro'
            ])
            ->orderByDesc('created_at')
            ->with([
                'user:id,firstname,lastname,phone',
                'farmer:id,firstname,lastname,phone',
                'year:id,name,speculation_id',
                'year.speculation:id,speculation_name',
                'purchaseItems:id,purchase_id,weight,amount,code',
                'depotventes:id,purchase_id,due_date'
            ])
            ->whereHas('user', function ($query) {
                $query->whereHas('agribusiness', function ($query) {
                    $query->where('agribusiness_id', '=', auth()->user()->agribusiness->id);
                });
            });

        $this->applyYearScope($purchases);

        $this->applySearchFilters($purchases);
        $this->applySelectedTypePurchaseFilter($purchases);

        return $purchases;
    }

    private function applySearchFilters($query)
    {
        $search = $this->getFilter('search');

        // Recherche générale — optimisée pour la volumétrie :
        //  - recherche par PRÉFIXE (« terme% ») → exploite les index (pas de joker en tête) ;
        //  - entités liées résolues EN AMONT (1 requête indexée chacune) puis filtre par
        //    clé étrangère indexée, au lieu de OR-EXISTS corrélés évalués par ligne ;
        //  - listes d'ids plafonnées (300) pour rester sous la limite SQL Server (2100 paramètres),
        //    en tenant compte des bindings déjà présents dans la requête du handler.
        if ($search) {
            $like = $search . '%';
            $phoneSearch = preg_replace('/[^0-9]/', '', $search); // chiffres uniquement (recherche téléphone par préfixe)
            $cap = 300;

            $farmerIds = Farmer::query()
                ->where(function ($q) use ($like, $phoneSearch) {
                    $q->where('lastname', 'like', $like)
                        ->orWhere('firstname', 'like', $like)
                        ->orWhere('residence', 'like', $like)
                        ->orWhere('delegation', 'like', $like);
                    if ($phoneSearch !== '') {
                        $q->orWhere('phone', 'like', $phoneSearch . '%');
                    }
                })
                ->limit($cap)->pluck('id');

            $userIds = User::query()
                ->where(function ($q) use ($like, $phoneSearch) {
                    $q->where('lastname', 'like', $like)
                        ->orWhere('firstname', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('username', 'like', $like);
                    if ($phoneSearch !== '') {
                        $q->orWhere('phone', 'like', $phoneSearch . '%');
                    }
                })
                ->limit($cap)->pluck('id');

            $purchaseIdsByCode = PurchaseItem::where('code', 'like', $like)
                ->limit($cap)->pluck('purchase_id');

            $yearIds = Year::where('name', 'like', $like)
                ->orWhere('price', 'like', $like)
                ->limit($cap)->pluck('id');

            $query->where(function ($q) use ($like, $farmerIds, $userIds, $purchaseIdsByCode, $yearIds) {
                $q->where('purchases.reference', 'like', $like)
                    ->orWhere('purchases.type', 'like', $like)
                    ->orWhere('purchases.origin', 'like', $like)
                    ->orWhere('purchases.status', 'like', $like)
                    ->orWhere('purchases.certifications', 'like', $like);

                if ($farmerIds->isNotEmpty()) {
                    $q->orWhereIn('purchases.farmer_id', $farmerIds);
                }
                if ($userIds->isNotEmpty()) {
                    $q->orWhereIn('purchases.user_id', $userIds);
                }
                if ($purchaseIdsByCode->isNotEmpty()) {
                    $q->orWhereIn('purchases.id', $purchaseIdsByCode);
                }
                if ($yearIds->isNotEmpty()) {
                    $q->orWhereIn('purchases.year_id', $yearIds);
                }
            });
        }

        // Appliquer les filtres avancés
        if (!empty($this->advancedFilters)) {
            foreach ($this->advancedFilters as $filter => $value) {
                if (empty($value)) continue;

                switch ($filter) {
                    case 'reference':
                        $query->where('purchases.reference', 'like', '%' . $value . '%');
                        break;
                    case 'type_achat':
                        if ($value === 'TOUT') {
                            break;
                        }
                        switch ($value) {
                            case 'VENTE DIRECTE':
                                $query->whereDoesntHave('depotventes');
                                break;
                            case 'DEPOT VENTE':
                                $query->whereHas('depotventes');
                                break;
                            case 'PAIEMENT EN ATTENTE':
                                $query->where('status', 'IMPAYE');
                                break;
                            case 'PAIEMENT EFFECTUÉ':
                                $query->where('status', 'PAYE');
                                break;
                            case 'PAIEMENT NON EFFECTUÉ':
                                $query->whereNull('status');
                                break;
                        }
                        break;
                    case 'canal_paiement':
                        // Mobile Money = gateway « MOBILE MONEY ». PUSH = tout le reste
                        // (gateway NULL des achats classiques, ou toute autre valeur).
                        if ($value === 'MOBILE_MONEY') {
                            $query->paidByMobileMoney();
                        } elseif ($value === 'PUSH') {
                            $query->paidByPush();
                        }
                        break;
                    case 'periode':
                        if (is_array($value)) {
                            $startDate = $value['start'] ?? null;
                            $endDate = $value['end'] ?? null;

                            // Bornes datetime (au lieu de whereDate) pour exploiter l'index sur created_at.
                            if ($startDate) {
                                $query->where('purchases.created_at', '>=', $startDate . ' 00:00:00');
                            }
                            if ($endDate) {
                                $query->where('purchases.created_at', '<=', $endDate . ' 23:59:59');
                            }
                        }
                        break;
                    case 'delegue_nom':
                        $query->whereHas('user', function ($q) use ($value) {
                            $q->where('users.lastname', 'like', '%' . $value . '%');
                        });
                        break;
                    case 'delegue_prenom':
                        $query->whereHas('user', function ($q) use ($value) {
                            $q->where('users.firstname', 'like', '%' . $value . '%');
                        });
                        break;
                    case 'delegue_telephone':
                        $phoneValue = preg_replace('/[^0-9]/', '', $value);
                        $query->whereHas('user', function ($q) use ($phoneValue) {
                            $q->whereRaw("users.phone LIKE ?", [$phoneValue . '%']);
                        });
                        break;
                    case 'producteur_nom':
                        $query->whereHas('farmer', function ($q) use ($value) {
                            $q->where('farmers.lastname', 'like', '%' . $value . '%');
                        });
                        break;
                    case 'producteur_prenom':
                        $query->whereHas('farmer', function ($q) use ($value) {
                            $q->where('farmers.firstname', 'like', '%' . $value . '%');
                        });
                        break;
                    case 'producteur_telephone':
                        $phoneValue = preg_replace('/[^0-9]/', '', $value);
                        $query->whereHas('farmer', function ($q) use ($phoneValue) {
                            $q->whereRaw("farmers.phone LIKE ?", [$phoneValue . '%']);
                        });
                        break;
                }
            }
        }
    }

    private function applySelectedTypePurchaseFilter($query)
    {
        if ($this->selectedTypePurchase === 'TOUT') {
            return $query;
        }

        switch ($this->selectedTypePurchase) {
            case 'VENTE DIRECTE':
                // Transactions sans "depotventes"
                $query->whereDoesntHave('depotventes');
                break;
            case 'DEPOT VENTE':
                // Transactions ayant "depotventes"
                $query->whereHas('depotventes');
                break;
            case 'PAIEMENT EN ATTENTE':
                // Statut "IMPAYE" ou NULL (attente de paiement)
                $query->where('status', 'IMPAYE');
                break;
            case 'PAIEMENT EFFECTUÉ':
                // Statut "PAYE"
                $query->where('status', 'PAYE');
                break;
            case 'PAIEMENT NON EFFECTUÉ':
                // Statut "IMPAYE" ou NULL (attente de paiement)
                $query->whereNull('status');
                break;
        }
    }
}
