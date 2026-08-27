<?php

namespace App\Http\Livewire\DepotVente;

use App\Models\Year;
use App\Models\Depotvente;
use App\Models\Speculation;
use App\Actions\GetSelectedYear;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class DepotventeTable extends DataTableComponent
{
    use LivewireAlert;

    public $year;
    public $year_id;

    protected string $tableName = 'depotventes';
    protected $listeners = [
        'refreshList' => 'query',
        'triggerExport' => 'exportSelected',
    ];

    public array $bulkActions = [];

    public function mount()
    {
        $this->year = (new GetSelectedYear())->run();
    }

    public function exportSelected()
    {
        $queryDepotVente = [
            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id()
        ];

        $this->emit('openModal', 'depot-vente.depot-vente-excel', ['queryDepotVente' => $queryDepotVente]);
    }

    public function filters(): array
    {
        return [
            'start_date' => Filter::make('Date de début')
                ->date([]),
            'end_date' => Filter::make('Date de fin')
                ->date([])
        ];
    }

    public function columns(): array
    {
        return [
            Column::make('Date de Transaction')
                ->format(function ($value, $column, $row) {
                    // Mise en forme commune a toute l'application : la date, puis
                    // l'heure en dessous. Voir format_date_two_lines() dans
                    // app/Utilities/helpers.php.
                    return format_date_two_lines(optional($row->purchase)->created_at);
                })
                ->asHtml(),

            Column::make('Réference', 'farmer_id')
                ->format(function ($value, $column, $row) {
                    return $row->purchase->reference;
                })
                ->sortable()
                ->addClass('ar'),
            Column::make('producteur/contact', 'farmer_id')
                ->format(function ($value, $column, $row) {
                    return view('backend.depot-vente.fullname', compact('row'));
                })
                ->sortable()
                ->addClass('ap'),

            Column::make('Montant à régler (FCFA)', 'purchase_id')
                ->format(function ($value, $column, $row) {
                    $data = format_amount($row->purchase->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->amount;
                    }, 0));

                    return view('backend.actions.html', compact('data'));
                })->addClass('am'),
                  Column::make('Quantité achetée (Kg)')
                ->format(function ($value, $column, $row) {
                    $data =  $row->purchase->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->weight;
                    }, 0);
                    return view('backend.actions.html', compact('data'));
                }),
            Column::make('Statut du paiement', 'purchase_id')
                ->format(function ($value, $column, $row) {
                    if ($row->status == "1") {
                        $data = "Paiement effectué";
                    } else {
                        $data = "Paiement non effectué";
                    }

                    return view('backend.actions.html', compact('data'));
                })
                ->addClass('as'),

            Column::make('Date d\'echeance', 'date_due')
                ->format(function ($value, $column, $row) {
                    return view('backend.depot-vente.due_date', compact('row'));
                })
                ->addClass('ad')
                ->sortable(),

            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {

                    $nameOne = "";
                    $nameTwo = "";
                    $linkOne = "";
                    $linkTwo = "";

                    $nameOne   = "Payer";
                    $nameTwo   = "Consulter";
                    $nameThree = "Réclamation";
                    $purchaseId = $row->purchase->id;
                    $linkTwo = route('backend.purchases.show', $purchaseId);
                    return view('backend.depot-vente.actions', compact('nameOne', 'nameTwo', 'nameThree', 'linkTwo', 'linkOne', 'row'));
                })->addClass('aa')
        ];
    }


    public function paiementDepotVente()
    {
        //dump('bonjour');
        $this->emit('payerClick');
    }

    // public function query():Builder {
    //     //Log::info("inside query");
    //     return Depotvente::query()
    //     ->join('farmers','farmers.id','=','depotventes.farmer_id')
    //     ->select('farmers.lastname','farmers.firstname','farmers.phone','farmers.civility','depotventes.*')
    //     ->whereHas('purchase', function($query){
    //         $query->where('year_id','=',session()->get('year_purchase_id'));
    //     })
    //     ->where('depotventes.agribusiness_id', '=', session()->get('currentUser')->agribusiness->id)
    //     ->orderBy('depotventes.created_at','desc')
    //     ->when($this->getFilter('search'), function ($query, $search) {
    //         $query->orWhere('farmers.civility', 'like', '%'.$search.'%');
    //         $query->orWhere('farmers.lastname', 'like', '%'.$search.'%');
    //         $query->orWhere('farmers.firstname', 'like', '%'.$search.'%');
    //         $query->orWhere('farmers.phone', 'like', '%'.$search.'%');
    //     });
    // }

    /**
     * ========================================================================
     *  LA RECHERCHE DE L'ÉCRAN « DÉPÔT VENTE »
     * ========================================================================
     *
     * Un seul champ, qui cherche à la fois dans le producteur (nom, prénom,
     * civilité, téléphone) et dans la référence de l'achat.
     *
     * ------------------------------------------------------------------------
     *  ⚠️ TOUT LE BLOC VIT DANS UN GROUPE, ET CE N'EST PAS COSMÉTIQUE
     * ------------------------------------------------------------------------
     *
     * En SQL, le ET lie plus fort que le OU. Sans le « where(function … ) » qui
     * entoure tout, le dernier « orWhereHas » se détachait du reste :
     *
     *     ... AND agribusiness_id = 12 AND EXISTS(producteur) OR EXISTS(reference)
     *
     * se lit par la base comme :
     *
     *     ( ... AND agribusiness_id = 12 AND EXISTS(producteur) ) OR EXISTS(reference)
     *
     * Autrement dit : dès qu'une référence d'achat correspondait au terme saisi,
     * la ligne remontait SANS le filtre de coopérative, SANS le filtre de
     * campagne et SANS « status = 0 ». Un utilisateur d'une coopérative pouvait
     * ainsi voir les dépôts-ventes d'une AUTRE coopérative en tapant une
     * référence — sans aucune erreur à l'écran pour le signaler. Le groupe
     * referme cette porte.
     *
     * ------------------------------------------------------------------------
     *  LE NUMÉRO DE TÉLÉPHONE EST COMPARÉ SANS SÉPARATEUR
     * ------------------------------------------------------------------------
     *
     * En base, un numéro est stocké en chiffres collés (« 0576919999 »). Mais on
     * le lit et on le dicte par paires — et c'est d'ailleurs ainsi que l'écran
     * l'affiche, via format_phone(). Un utilisateur qui recopie ce qu'il voit
     * tape donc « 05 76 91 99 99 », et l'ancienne recherche ne trouvait RIEN :
     * les espaces partaient dans le LIKE tels quels.
     *
     * On retire donc tout ce qui n'est pas un chiffre du terme saisi avant de
     * comparer. Le « +225 » et les tirets sont couverts par la même règle.
     *
     * ⚠️ Le terme d'origine est conservé pour les autres colonnes : normaliser
     * la recherche entière casserait « KOUAME YAO ».
     *
     * Quand le terme ne contient aucun chiffre (une recherche par nom), la
     * clause téléphone est simplement ABSENTE — et non comparée à une chaîne
     * vide, qui correspondrait à tous les numéros.
     */
    private function appliquerRecherche(Builder $query, $recherche): void
    {
        $telephone = preg_replace('/[^0-9]/', '', $recherche);

        $query->where(function (Builder $groupe) use ($recherche, $telephone) {
            $groupe->whereHas('farmer', function (Builder $q) use ($recherche, $telephone) {
                $q->where('lastname', 'like', '%' . $recherche . '%')
                    ->orWhere('firstname', 'like', '%' . $recherche . '%')
                    ->orWhere('civility', 'like', '%' . $recherche . '%');

                if ($telephone !== '') {
                    $q->orWhere('phone', 'like', '%' . $telephone . '%');
                }
            });

            $groupe->orWhereHas('purchase', function (Builder $q) use ($recherche) {
                $q->where('reference', 'like', '%' . $recherche . '%');
            });
        });
    }

    public function query(): Builder
    {

        $speculation_id = session()->get('speculation_id');
        if (is_null($speculation_id)) {
            $speculation_id = Speculation::where('speculation_name', 'Cacao')->get()->first()->id;
        }

        if ($speculation_id !== 'tout') {
            $year_id = Year::where('speculation_id', $speculation_id)->get()->pluck('id')->toArray();

            return Depotvente::query()
                ->latest('created_at')
                ->where('status', 0)
                ->with('farmer', 'agribusiness', 'purchase')
                ->where('agribusiness_id', '=', session()->get('currentUser')->agribusiness->id)
                ->whereHas('purchase', function ($query) use ($year_id) {
                    $query->whereIn('year_id', $year_id);
                })
                ->when($this->getFilter('search'), function ($query, $search) {
                    $this->appliquerRecherche($query, $search);
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        } else {
            $years = Year::where('state', 1)->get()->pluck('id')->toArray();

            return Depotvente::query()
                ->latest('created_at')
                ->where('status', 0)
                ->with('farmer', 'agribusiness', 'purchase')
                ->where('agribusiness_id', '=', session()->get('currentUser')->agribusiness->id)
                ->whereHas('purchase', function ($query) use ($years) {
                    //$query->whereIn('year_id',$years);
                })
                ->when($this->getFilter('search'), function ($query, $search) {
                    $this->appliquerRecherche($query, $search);
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }
    }
}
