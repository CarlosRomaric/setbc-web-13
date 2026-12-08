<?php

namespace App\Http\Livewire\PaiementFailed;

use Carbon\Carbon;
use App\Models\Purchase;
use App\Models\PaiementFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class PaiementFailedTable extends DataTableComponent
{
    use LivewireAlert;

    public $selectedPayementMethod;

    protected $listeners = [
        'refreshList' => 'query',
        'getStatus',
        'triggerExport' => 'exportSelected',
    ];

    public array $sortNames = [
        'created_at' => 'Date',
    ];

    /**
     * ⚠️ L'IDENTIFIANT LIVEWIRE EST TRANSMIS AU PARENT.
     *
     * Livewire construit chaque composant avec son identifiant : new Table($id).
     * Ce constructeur appelait le constructeur parent SANS le transmettre : le
     * parent en tirait un nouveau au hasard à chaque requête, et le composant
     * changeait d'identité d'un clic à l'autre.
     */
    public function __construct($id = null)
    {
        parent::__construct($id);
        $this->selectedPayementMethod = 'tout';
    }

    public array $bulkActions = [];

    protected string $tableName = 'paiement_failed';

    public function exportSelected()
    {
        $queryPaiementFailed = [
            'userId' => auth()->user()->id,
            'user_type' => auth()->user()->type,
        ];

        $this->emit('openModal', 'paiement-failed.paiement-failed-excel', ['queryPaiementFailed' => $queryPaiementFailed]);
    }

    public function filters(): array
    {
        return [
            'start_date' => Filter::make('Date de début')
                ->date([]),
            'end_date' => Filter::make('Date de fin')
                ->date([]),
            // Un operateur ne doit pas confondre un paiement REFUSE par Push (a
            // relancer) et un paiement dont Push n'a pas encore donne le sort
            // (relance bloquee, mise a jour automatique).
            'etat' => Filter::make('Etat du paiement')
                ->select([
                    '' => 'Tous',
                    'echec' => 'Echec - a relancer',
                    'verification' => 'En verification Push',
                ]),
        ];
    }

    public function getStatus($value)
    {
        $this->selectedPayementMethod = $value;
        //dd($this->selectedStatus);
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
        $userType = auth()->user()->type;
        switch ($userType) {
            case 'AUTRES':
                return [
                    Column::make('Date')
                        ->format(function ($value, $column, $row) {
                            $sixMonthsAgo = Carbon::now()->subMonths(6);
                            $paymentDate = Carbon::parse($row->created_at);

                            if ($paymentDate->lt($sixMonthsAgo)) {
                                // Le pavé d'alerte a un fond ROUGE : le gris habituel
                                // de l'heure y serait presque illisible, justement sur
                                // les lignes qu'on veut faire remarquer.
                                $date = format_date_two_lines($row->created_at, 'd-m-Y', 'H:i:s', 'text-gray-100');

                                return view('backend.paiement-failed.date-with-warning', compact('date'));
                            }

                            return format_date_two_lines($row->created_at);
                        })
                        ->asHtml(),
                    Column::make('Reference', 'reference'),
                    Column::make('Mode de paiement')
                        ->format(function ($value, $column, $row) {
                            return view('backend.paiement-failed.payment-type', compact('row'));
                        }),
                    Column::make('Délégué/Contact')
                        ->format(function ($value, $column, $row) {
                            // Le numéro reste en rouge : sur un écran de paiements en
                            // échec, c'est lui qu'on regarde. Le nom, lui, garde la
                            // couleur normale — le teindre en rouge lui ferait dire
                            // que le délégué est en cause, ce qui n'est pas le propos.
                            return format_person_contact($row->user, 'text-red-500');
                        })
                        ->asHtml(),

                    Column::make('Producteur/Contact')
                        ->format(function ($value, $column, $row) {
                            return format_person_contact($row->farmer);
                        })
                        ->asHtml(),
                    Column::make('Montant (FCFA)')
                        ->format(function ($value, $column, $row) {
                            return $row->purchaseItems->sum('amount');
                        }),
                    Column::make('Actions', 'id')
                        ->format(function ($value, $column, $row) {
                            $nameOne = "Raison";
                            $nameTwo = "Consulter";
                            $purchaseId = Purchase::where('reference', $row->reference)->value('id') ?? '';
                            $linkTwo = (!empty($purchaseId)) ? route('backend.purchases.show', $purchaseId) : "";
                            $nameFour = "Reclamation";
                            return view('backend.paiement-failed.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'nameFour', 'row'));
                        })
                ];
                break;

            case ('CONSEIL' || 'DELEGATION' || 'COOPERATIVE' || 'COOPERATIVE-SUPERVISEUR'):
                return [
                    Column::make('Date')
                        ->format(function ($value, $column, $row) {
                            $sixMonthsAgo = Carbon::now()->subMonths(6);
                            $paymentDate = Carbon::parse($row->created_at);

                            if ($paymentDate->lt($sixMonthsAgo)) {
                                // Le pavé d'alerte a un fond ROUGE : le gris habituel
                                // de l'heure y serait presque illisible, justement sur
                                // les lignes qu'on veut faire remarquer.
                                $date = format_date_two_lines($row->created_at, 'd-m-Y', 'H:i:s', 'text-gray-100');

                                return view('backend.paiement-failed.date-with-warning', compact('date'));
                            }

                            return format_date_two_lines($row->created_at);
                        })
                        ->asHtml(),
                    Column::make('Reference', 'reference'),
                    Column::make('Mode de paiement', 'type')
                        ->format(function ($value, $column, $row) {
                            return view('backend.paiement-failed.payment-type', compact('row'));
                        }),
                    Column::make('Délégué/Contact', 'sender')
                        ->format(function ($value, $column, $row) {
                            // Le numéro reste en rouge : sur un écran de paiements en
                            // échec, c'est lui qu'on regarde. Le nom, lui, garde la
                            // couleur normale — le teindre en rouge lui ferait dire
                            // que le délégué est en cause, ce qui n'est pas le propos.
                            return format_person_contact($row->user, 'text-red-500');
                        })
                        ->asHtml(),

                    Column::make('Producteur/Contact')
                        ->format(function ($value, $column, $row) {
                            return format_person_contact($row->farmer);
                        })
                        ->asHtml(),
                    Column::make('Montant (FCFA)')
                        ->format(function ($value, $column, $row) {
                            return $row->purchaseItems->sum('amount');
                        }),
                    Column::make('Actions', 'id')
                        ->format(function ($value, $column, $row) {

                            $nameTwo = "Consulter";
                            $purchaseId = Purchase::where('reference', $row->reference)->first()->id;
                            $linkTwo = route('backend.purchases.show', $purchaseId);
                            $nameFour = "Reclamation";
                            return view('backend.paiement-failed.actions', compact('nameTwo', 'linkTwo', 'nameFour',  'row'));
                        })
                ];
                break;


            default:

                break;
        }
    }
    /*
       public function query(): Builder
       {

           $searchType = $this->getFilter('type');
           $query = PaiementFailed::query()
                       ->where('status','IMPAYE')
                       ->orderByDesc('created_at')
                       ->with('user')
                       ->when($this->getFilter('search'), function($query, $search){
                           $query->where('reference','like','%'.$search.'%')
                                  ->orWhereHas('user',function($userquery) use ($search){
                               $userquery->where('firstname','like','%'.$search.'%');
                               $userquery->orWhere('lastname','like','%'.$search.'%');
                           })
                           ->orWhere('sender','like','%'.$search.'%')
                           ->orWhere('receiver','like','%'.$search.'%')
                           ->orWhere('amount','like','%'.$search.'%');

                       })->when($this->getFilter('start_date'), function ($query, $startDate) {
                           $query->whereDate('created_at', '>=', $startDate);
                       })->when($this->getFilter('end_date'), function ($query, $endDate) {
                           $query->whereDate('created_at', '<=', $endDate);
                       })

                       ->fromAgribusinessAndBuyer();

                       if($this->selectedPayementMethod !=='tout'){
                           if($this->selectedPayementMethod == 'en ligne'){
                             $query->where('type','ONLINE');
                           }else{
                             $query->where('type','OFFLINE');
                           }
                         }


           return $query;
       }
   */

    public function query(): Builder
    {
        $user = auth()->user();

        if ($user->type == "AUTRES" || $user->type == "CONSEIL") {
            $searchType = $this->getFilter('type');
            $query = Purchase::query()
                ->where('status', 'IMPAYE')
                ->orderByDesc('created_at')
                ->with('user', 'paiementFaileds')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where('reference', 'like', '%' . $search . '%')
                        ->orWhereHas('user', function ($userquery) use ($search) {
                            $userquery->where('firstname', 'like', '%' . $search . '%');
                            $userquery->orWhere('lastname', 'like', '%' . $search . '%');
                            $userquery->orWhere('phone', 'like', '%' . $search . '%');
                        });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        if ($user->type == 'DELEGATION') {
            $searchType = $this->getFilter('type');
            $query = Purchase::query()
                ->where('status', 'IMPAYE')
                ->orderByDesc('created_at')
                ->with('user', 'paiementFaileds')
                ->whereHas('user', function ($query) use ($user) {
                    $query->where('departement', '=', $user->delegation->delegation_name);
                })
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where('reference', 'like', '%' . $search . '%')
                        ->orWhereHas('user', function ($userquery) use ($search) {
                            $userquery->where('firstname', 'like', '%' . $search . '%');
                            $userquery->orWhere('lastname', 'like', '%' . $search . '%');
                            $userquery->orWhere('phone', 'like', '%' . $search . '%');
                        });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }

        if ($user->type == 'COOPERATIVE' || $user->type == 'COOPERATIVE-SUPERVISEUR' || $user->type == 'ADG') {
            $searchType = $this->getFilter('type');
            $query = Purchase::query()
                ->where('status', 'IMPAYE')
                ->orderByDesc('created_at')
                ->with('user', 'paiementFaileds')
                ->whereHas('user', function ($query) use ($user) {
                    $query->where('agribusiness_id', '=', $user->agribusiness_id);
                })
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where('reference', 'like', '%' . $search . '%')
                        ->orWhereHas('user', function ($userquery) use ($search) {
                            $userquery->where('firstname', 'like', '%' . $search . '%');
                            $userquery->orWhere('lastname', 'like', '%' . $search . '%');
                            $userquery->orWhere('phone', 'like', '%' . $search . '%');
                        });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }


        if ($this->selectedPayementMethod !== 'tout') {
            if ($this->selectedPayementMethod == 'en ligne') {
                $query->where('origin', 'ONLINE');
            } else {
                $query->where('origin', 'OFFLINE');
            }
        }

        if ($etat = $this->getFilter('etat')) {
            $enVerification = ($etat === 'verification');
            $query->whereHas('paiementFaileds', function ($q) use ($enVerification) {
                $q->where('status', 'IMPAYE')->where('pending_verification', $enVerification);
            });
        }

        return $query;
    }
}
