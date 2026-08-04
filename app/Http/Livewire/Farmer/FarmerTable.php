<?php

namespace App\Http\Livewire\Farmer;

use Log;
use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\User;

use App\Actions\GetSelectedYear;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use App\Http\Livewire\ExportExcel\ExportExcelStreaming;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

/**
 * ============================================================================
 *  LA LISTE DES PRODUCTEURS
 * ============================================================================
 *
 * ⚠️ **PLUS D'UN MILLION DE PRODUCTEURS EN PRODUCTION** (SQL Server). Tout ce qui
 * est écrit dans query() s'exécute sur cette volumétrie : une condition mal posée
 * ne rend pas l'écran « un peu lent », elle le rend inutilisable.
 *
 * ----------------------------------------------------------------------------
 *  DEUX RÈGLES À NE JAMAIS PERDRE DE VUE EN TOUCHANT À CE FICHIER
 * ----------------------------------------------------------------------------
 *
 * 1. 🔐 **LE CLOISONNEMENT EST NON NÉGOCIABLE.** Une coopérative ne voit que ses
 *    producteurs, une délégation que ceux de sa délégation. Toute condition de
 *    recherche doit être posée **dans un groupe** (`where(function ($q) { … })`),
 *    jamais à plat : un `orWhere` à plat sort du cloisonnement et fait fuiter les
 *    données des autres coopératives. C'est arrivé — voir
 *    `tests/Feature/Farmer/FarmerTableSearchTest.php`, qui garde cette porte.
 *
 * 2. ⚡ **PAS DE JOKER EN TÊTE DE MOTIF.** On cherche par PRÉFIXE (`terme%`), pas
 *    par `%terme%` : un joker en tête interdit à la base d'utiliser un index et
 *    déclenche un balayage complet de la table à chaque frappe.
 *
 * Même patron que Purchase\PurchaseTable : la case de recherche par défaut est
 * masquée au profit d'un composant de critères nommés (Farmer\AdvancedFarmerFilter),
 * et les entités liées sont résolues EN AMONT puis filtrées par clé étrangère
 * indexée, au lieu de sous-requêtes corrélées évaluées ligne par ligne.
 */
class FarmerTable extends DataTableComponent
{
    use LivewireAlert;

    /** Masque la case de recherche du socle : Farmer\AdvancedFarmerFilter la remplace. */
    public bool $showSearch = false;

    protected int $defaultPerPage = 25;

    protected array $computableProperties = ['search'];

    /** Les critères nommés reçus du filtre avancé (voir applySearchFilters). */
    public array $advancedFilters = [];

    protected $listeners = [
        'refreshList' => 'query',
        'applyAdvancedFilters' => 'applyAdvancedFilters',
        'resetAdvancedFilters' => 'resetAdvancedFilters',
        'resetFarmerTable' => 'resetTable',
    ];

    public array $sortNames = [
        'lastname' => 'Nom',
        'firstname' => 'Prénoms',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        // 'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'farmers';

    /**
     * Plafond du nombre d'ids resolus en amont lors d'une recherche.
     *
     * SQL Server refuse au-dela de 2100 parametres dans une requete. On reste tres
     * en dessous : au-dela de 300 cooperatives correspondantes, le terme saisi est
     * de toute facon trop vague pour etre utile.
     */
    private const SEARCH_ID_CAP = 300;



    public function filters(): array
    {
        return [
            'start_date' => Filter::make('Date de début')
                ->date([]),
            'end_date' => Filter::make('Date de fin')
                ->date([])
        ];
    }

    public function exportSelected()
    {

        //$queryFarmer = $this->query()->pluck('id');

        $userId = auth()->user()->id;

        $this->emit('openModal', 'farmer.farmer-excel', ['userId' => $userId]);
    }

    public function getDataForExcel()
    {
        $data = [];
        foreach ($this->query()->get() as $row) {
            $year = (new GetSelectedYear())->run();

            $weight = $row->purchases()->where('year_id', $year->id)->get()->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0);

            $amount_no_push = format_amount($row->totalAmountQuery($row->id) - $row->totalPushAmountQuery($row->id));
            $amount_push = format_amount($row->totalPushAmountQuery($row->id));

            $data[] = [
                'Matricule' => $row->identifier,
                'Nom et prénoms' => $row->civility . ' ' . $row->lastname . ' ' . $row->firstname . ' ' . $row->phone,
                'Département/Délégation' => `$row->agribusiness ? $row->agribusiness->departement :. '-'.$row->agribusiness && $row->agribusiness->delegation ? $row->agribusiness->delegation->delegation_name : ''`,
                'Qte vendue /Quota' => $weight . ' / ' . $row->getQuotaFarmers(),
                'Montant réglé (FCFA)' => format_amount($row->totalAmountQuery($row->id)),
                'Montant réglé en PUSH / CASH (FCFA)' => $amount_push . ' / ' . $amount_no_push,

            ];
        }
        return $data;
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
            Column::make('Matricule', 'picture')
                ->format(function ($value, $column, $row) {
                    // return view('backend.farmer.picture', compact('row'));
                    return $row->identifier;
                }),
            Column::make('Nom et prénoms', 'lastname')
                ->format(function ($value, $column, $row) {
                    return view('backend.farmer.fullname', compact('row'));
                })
                ->sortable(),
            Column::make('Département/Délégation')
                ->format(function ($value, $column, $row) {
                    return view('backend.farmer.department', compact('row'));
                })
                ->sortable(),
            Column::make('Quantité vendue (kg) ')
                ->format(function ($value, $column, $row) {
                    $year = (new GetSelectedYear())->run();

                    $weight = $row->purchases()->where('year_id', $year->id)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                    return $weight;
                }),
            Column::make('Montant réglé (FCFA)')
                ->format(function ($value, $column, $row) {
                    return format_amount($row->totalAmountQuery($row->id));
                }),
            Column::make('Montant réglé en PUSH / ESPECES (FCFA)', 'amount_push')
                ->format(function ($value, $column, $row) {
                    //$data['amount_no_push'] = format_amount($row->totalCashQuery($row->id));

                    $data['amount_push'] = format_amount($row->totalPushAmountQuery($row->id));
                    $data['amount_no_push'] = format_amount($row->totalAmountQuery($row->id) - $row->totalPushAmountQuery($row->id));
                    return view('backend.farmer.amount', compact('data'));
                }),
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    if (Gate::check('PRODUCTEUR EDITION') || Gate::check('PRODUCTEUR DETAIL')) {

                        $nameOne = "";
                        $nameTwo = "";
                        $linkTwo = "";

                        if (Gate::check('PRODUCTEUR EDITION')) {
                            $nameOne = "Modifier";
                        }

                        if (Gate::check('PRODUCTEUR DETAIL')) {
                            $nameTwo = "Détails";
                            $linkTwo = route('backend.farmers.show', ['farmer' => $value]);
                        }

                        // Bouton "Numéro Mobile Money" : réservé à qui peut éditer le producteur,
                        // puisqu'il permet d'activer/désactiver un numéro. On passe l'id du
                        // producteur ; la vue ouvre la modale d'historique des numéros.
                        $mobileMoneyFarmerId = Gate::check('PRODUCTEUR EDITION') ? $row->id : null;

                        return view('backend.farmer.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'mobileMoneyFarmerId', 'row'));
                    }
                    return null;
                })
        ];
    }

    // ------------------------------------------------------------------------
    // LES CRITÈRES REÇUS DU FILTRE AVANCÉ
    // ------------------------------------------------------------------------

    /** Émis par Farmer\AdvancedFarmerFilter quand l'utilisateur clique « Valider ». */
    public function applyAdvancedFilters($filters): void
    {
        $this->advancedFilters = $filters;
        $this->setPage(1);
    }

    public function resetAdvancedFilters(): void
    {
        $this->advancedFilters = [];
        $this->setPage(1);
    }

    /** Remise à zéro complète (bouton « Réinitialiser » du filtre avancé). */
    public function resetTable(): void
    {
        $this->advancedFilters = [];
        $this->setPage(1);
        $this->filters['search'] = null;
    }

    // ------------------------------------------------------------------------
    // LA REQUÊTE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ L'ORDRE DES TROIS ÉTAPES EST LA SÉCURITÉ DE CET ÉCRAN.
     *
     * On pose D'ABORD le cloisonnement, PUIS les critères — et ces derniers sont
     * toujours enfermés dans un groupe. Inverser, ou oublier le groupe, laisse un
     * « OR » s'échapper du cloisonnement et fait apparaître les producteurs des
     * autres coopératives.
     */
    public function query(): Builder
    {
        $query = $this->scopedQuery();

        $this->applySearchFilters($query);
        $this->applyDateFilters($query);

        return $query;
    }

    /**
     * Le socle commun : les seules colonnes affichées, et les relations dont les
     * cellules ont besoin.
     *
     * Le « select » explicite évite de rapatrier toute la fiche producteur (photo,
     * pièces, coordonnées…) pour n'en afficher que cinq champs. Les deux relations
     * sont préchargées parce que la colonne « Département/Délégation » les
     * traverse : sans cela, c'est deux requêtes de plus PAR LIGNE affichée.
     *
     * L'ancienne version préchargeait aussi « purchases » — c'est-à-dire TOUS les
     * achats de chaque producteur listé — sans qu'aucune colonne s'en serve (elles
     * refont leur propre requête). C'était du transfert pur, pour rien.
     */
    private function baseQuery(): Builder
    {
        return Farmer::query()
            ->select([
                'farmers.id',
                'farmers.identifier',
                'farmers.civility',
                'farmers.lastname',
                'farmers.firstname',
                'farmers.phone',
                'farmers.agribusiness_id',
                'farmers.created_at',
            ])
            ->with([
                'agribusiness:id,name,sigle,delegation_id',
                'agribusiness.delegation:id,delegation_name',
            ])
            /**
             * ⚠️ UN TRI EXPLICITE EST OBLIGATOIRE, PAS COSMÉTIQUE.
             *
             * Sans ORDER BY, une base est libre de renvoyer les lignes dans
             * l'ordre qui l'arrange — et cet ordre peut CHANGER d'une requête à
             * l'autre. Avec de la pagination par-dessus, le même producteur
             * apparaît alors deux fois pendant qu'un autre n'apparaît jamais.
             * Invisible sur 50 lignes en local, garanti sur un million en prod.
             */
            ->orderByDesc('farmers.created_at');
    }

    /**
     * 🔐 LE CLOISONNEMENT : qui a le droit de voir quels producteurs.
     *
     * Le lien producteur - coopérative passe par les ACHATS (c'est le délégué qui
     * achète qui rattache le producteur), d'où les « whereHas('purchases') ».
     */
    private function scopedQuery(): Builder
    {
        $user = auth()->user();

        // Une délégation voit les producteurs des coopératives de SA délégation.
        if ($user->type === 'DELEGATION') {
            return $this->baseQuery()->whereHas('purchases', function ($query) use ($user) {
                $query->whereHas('user', function ($query) use ($user) {
                    $query->whereHas('agribusiness', function ($query) use ($user) {
                        $query->where('delegation_id', '=', $user->delegation_id);
                    });
                });
            });
        }

        // Le développeur voit tout : c'est le seul profil sans cloisonnement.
        if ($user->isDeveloper()) {
            return $this->baseQuery();
        }

        // L'administrateur voit les producteurs ayant acheté auprès d'un délégué.
        if ($user->isAdmin()) {
            return $this->baseQuery()->whereHas('purchases', function ($query) {
                $query->whereHas('user', function ($query) {
                    $query->where('type', 'DELEGUE');
                });
            });
        }

        // Tout le reste : profil coopérative, borné à SA coopérative.
        //
        // On lit la colonne agribusiness_id plutôt que de recharger la relation
        // ($user->agribusiness()->first()->id) : c'est la même valeur, sans la
        // requête — et sans le fatal « property id on null » que provoquait un
        // compte sans coopérative rattachée.
        $agribusinessId = $user->agribusiness_id;

        if (is_null($agribusinessId)) {
            // Aucun périmètre : on ne montre RIEN. Jamais « tout » par défaut —
            // un cloisonnement qui échoue doit fermer, pas ouvrir.
            return $this->baseQuery()->whereRaw('1 = 0');
        }

        return $this->baseQuery()->whereHas('purchases', function ($query) use ($agribusinessId) {
            $query->whereHas('user', function ($query) use ($agribusinessId) {
                $query->where('agribusiness_id', $agribusinessId);
            });
        });
    }

    /**
     * La recherche générale + les critères nommés.
     *
     * ⚠️ DEUX RÈGLES, RAPPELÉES ICI PARCE QUE C'EST ICI QU'ON LES CASSE :
     *
     * 1. **Tout le bloc de recherche vit dans UN groupe** (« where(function … ) »).
     *    Sans lui, le premier « orWhere » annule le cloisonnement posé plus haut —
     *    AND lie plus fort que OR — et la liste se met à montrer les producteurs
     *    des autres coopératives, sans la moindre erreur visible.
     *
     * 2. **Recherche par PRÉFIXE** (« terme% »), jamais « %terme% ». Un joker en
     *    tête interdit l'usage des index : sur un million de lignes, c'est un
     *    balayage complet de la table à chaque frappe.
     */
    private function applySearchFilters($query): void
    {
        $search = $this->getFilter('search');

        if ($search) {
            $like = $search . '%';
            $phone = preg_replace('/[^0-9]/', '', $search);

            // La coopérative est une entité LIÉE : on résout ses ids en une requête
            // indexée, puis on filtre sur la clé étrangère. Un « orWhereHas » ici
            // produirait une sous-requête corrélée réévaluée pour CHAQUE ligne de
            // farmers — le patron que PurchaseTable a déjà abandonné.
            $agribusinessIds = Agribusiness::query()
                ->where(function ($q) use ($like) {
                    $q->where('name', 'like', $like)
                        ->orWhere('sigle', 'like', $like);
                })
                ->limit(self::SEARCH_ID_CAP)
                ->pluck('id');

            $query->where(function ($q) use ($like, $phone, $agribusinessIds) {
                $q->where('farmers.identifier', 'like', $like)
                    ->orWhere('farmers.lastname', 'like', $like)
                    ->orWhere('farmers.firstname', 'like', $like);

                // Le numéro est stocké sans séparateur : on compare des chiffres à
                // des chiffres, sinon « 07 00 00 » ne trouve jamais rien.
                if ($phone !== '') {
                    $q->orWhere('farmers.phone', 'like', $phone . '%');
                }

                if ($agribusinessIds->isNotEmpty()) {
                    $q->orWhereIn('farmers.agribusiness_id', $agribusinessIds);
                }
            });
        }

        // Les critères nommés s'ajoutent en ET : chacun restreint davantage.
        foreach ($this->advancedFilters as $filter => $value) {
            // Un critère ajouté puis laissé vide ne doit rien restreindre, sinon la
            // liste se viderait sans que l'utilisateur comprenne pourquoi.
            if (is_string($value) && trim($value) === '') {
                continue;
            }

            if (empty($value)) {
                continue;
            }

            switch ($filter) {
                case 'matricule':
                    $query->where('farmers.identifier', 'like', $value . '%');
                    break;

                case 'nom':
                    $query->where('farmers.lastname', 'like', $value . '%');
                    break;

                case 'prenom':
                    $query->where('farmers.firstname', 'like', $value . '%');
                    break;

                case 'telephone':
                    // On renettoie ici : le composant le fait déjà pour le confort
                    // de saisie, mais une requête Livewire peut être forgée à la
                    // main. Ce qui garde une règle, c'est toujours le serveur.
                    $digits = preg_replace('/[^0-9]/', '', $value);
                    if ($digits !== '') {
                        $query->where('farmers.phone', 'like', $digits . '%');
                    }
                    break;

                case 'cooperative':
                    $ids = Agribusiness::query()
                        ->where(function ($q) use ($value) {
                            $q->where('name', 'like', $value . '%')
                                ->orWhere('sigle', 'like', $value . '%');
                        })
                        ->limit(self::SEARCH_ID_CAP)
                        ->pluck('id');

                    // Aucune coopérative ne correspond -> aucun producteur. Sans ce
                    // cas, un whereIn vide n'aurait aucun effet et l'utilisateur
                    // croirait regarder une liste filtrée.
                    $query->whereIn('farmers.agribusiness_id', $ids->isEmpty() ? [null] : $ids->all());
                    break;

                case 'periode':
                    if (is_array($value)) {
                        $start = $value['start'] ?? null;
                        $end = $value['end'] ?? null;

                        // Bornes datetime plutôt que whereDate : whereDate applique
                        // une fonction à la colonne, ce qui empêche l'index de servir.
                        if ($start) {
                            $query->where('farmers.created_at', '>=', $start . ' 00:00:00');
                        }
                        if ($end) {
                            $query->where('farmers.created_at', '<=', $end . ' 23:59:59');
                        }
                    }
                    break;
            }
        }
    }

    /** Les deux filtres de date du socle (« Date de début » / « Date de fin »). */
    private function applyDateFilters($query): void
    {
        if ($start = $this->getFilter('start_date')) {
            $query->where('farmers.created_at', '>=', $start . ' 00:00:00');
        }

        if ($end = $this->getFilter('end_date')) {
            $query->where('farmers.created_at', '<=', $end . ' 23:59:59');
        }
    }
}
