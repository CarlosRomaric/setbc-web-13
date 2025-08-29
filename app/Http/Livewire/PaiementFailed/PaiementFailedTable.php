<?php

namespace App\Http\Livewire\PaiementFailed;

use Carbon\Carbon;
use App\Models\Purchase;
use App\Models\PaiementFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use App\Http\Livewire\ExportExcel\PaiementFailedExcel;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class PaiementFailedTable extends DataTableComponent
{
    use LivewireAlert;

    public $selectedPayementMethod;

    protected $listeners = [
        'refreshList' => 'query',
        'getStatus'
    ];

    public array $sortNames = [
        'created_at' => 'Date',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->selectedPayementMethod = 'tout';
    }

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
    ];

    protected string $tableName = 'paiement_failed';

    public function exportSelected()
    {
        $queryPaiementFailed = $this->query()->get();

        $this->emit('openModal', 'paiement-failed.paiement-failed-excel');
    }

    public function getDataForExport()
    {
        $data = [];

        foreach ($this->query()->get() as $row) {
            if (isset($row->sender)) {
                $numeroTelephone = $row->sender; // Numéro de téléphone sans formatage

                // Extraire les 3 premiers chiffres
                $firstThreeDigits = substr($numeroTelephone, 0, 3);

                // Extraire les chiffres restants
                $remainingDigits = substr($numeroTelephone, 3);

                // Diviser la chaîne de caractères en groupes de trois chiffres
                $groupes = str_split($remainingDigits, 2);
                // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = $firstThreeDigits . ' ' . implode(' ', $groupes);
            } else {
                $numeroTelephone = $row->phone;
                // Diviser la chaîne de caractères en groupes de deux chiffres
                $groupes = str_split($numeroTelephone, 2);

                // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = implode(' ', $groupes);
            }

            if ($row->status == 'IMPAYE') {
                $status = 'EN COURS';
            } else {
                $status = 'PAYE';
            }

            $data[] = [
                //'Date' => date_format_fr($row->created_at),
                'Date' => date('d-m-Y H:i:s', strtotime($row->created_at)),
                'Reference' => $row->reference,
                'Mode de paiement' => $row->type . ' ' . $status,
                'Expéditeur' => $numeroTelephoneFormate,
                'Destinataire' => $numeroTelephoneFormate,
                'Montant (XOF)' => $row->amount,
                'Effectué par' => $row->user ? "{$row->user->lastname} {$row->user->firstname}" : "",
                // Ajoutez d'autres colonnes ici si nécessaire
            ];
        }

        return $data;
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
                            $date = date('d-m-Y H:i:s', strtotime($row->created_at));
                            $sixMonthsAgo = Carbon::now()->subMonths(6);
                            $paymentDate = Carbon::parse($row->created_at);

                            if ($paymentDate->lt($sixMonthsAgo)) {
                                return '<div class="flex items-center gap-2">
                                    <span class="blinking-danger">⚠️</span>
                                    <span>' . $date . '</span>
                                </div>';
                            }
                            return $date;
                        })->html(),
                    Column::make('Reference', 'reference'),
                    Column::make('Mode de paiement')
                        ->format(function ($value, $column, $row) {
                            return view('backend.paiement-failed.payment-type', compact('row'));
                        }),
                    Column::make('Numero Delegue')
                        ->format(function ($value, $column, $row) {

                            $numeroTelephone = $row->user->phone;
                            if (substr($numeroTelephone, 0, 3) === "225") {
                                $numeroTelephone = substr($numeroTelephone, 3); // Supprimer "225"
                            }

                            $groupes = str_split($numeroTelephone, 2);
                            // Joindre les groupes avec des espaces
                            $numeroTelephoneFormate = implode(' ', $groupes);

                            return $numeroTelephoneFormate;
                        })->addClass('text-red-500'),

                    Column::make('Numéro Producteur')
                        ->format(function ($value, $column, $row) {
                            $numeroTelephone = $row->farmer->phone;
                            if (substr($numeroTelephone, 0, 3) === "225") {
                                $numeroTelephone = substr($numeroTelephone, 3); // Supprimer "225"
                            }

                            $groupes = str_split($numeroTelephone, 2);
                            // Joindre les groupes avec des espaces
                            $numeroTelephoneFormate = implode(' ', $groupes);

                            return $numeroTelephoneFormate;
                        }),
                    Column::make('Montant (FCFA)')
                        ->format(function ($value, $column, $row) {
                            return $row->purchaseItems->sum('amount');
                        }),
                    Column::make('Effectué par:')
                        ->format(function ($value, $column, $row) {
                            return $row->user ? "{$row->user->lastname} {$row->user->firstname}" : "";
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
                            $date = date('d-m-Y H:i:s', strtotime($row->created_at));
                            $sixMonthsAgo = Carbon::now()->subMonths(6);
                            $paymentDate = Carbon::parse($row->created_at);

                            if ($paymentDate->lt($sixMonthsAgo)) {
                                return '<div class="flex items-center gap-2">
                                    <span class="blinking-danger">⚠️</span>
                                    <span>' . $date . '</span>
                                </div>';
                            }
                            return $date;
                        })->html(),
                    Column::make('Reference', 'reference'),
                    Column::make('Mode de paiement', 'type')
                        ->format(function ($value, $column, $row) {
                            return view('backend.paiement-failed.payment-type', compact('row'));
                        }),
                    Column::make('Numero Delegue', 'sender')
                        ->format(function ($value, $column, $row) {

                            $numeroTelephone = $row->user->phone;
                            if (substr($numeroTelephone, 0, 3) === "225") {
                                $numeroTelephone = substr($numeroTelephone, 3); // Supprimer "225"
                            }

                            $groupes = str_split($numeroTelephone, 2);
                            // Joindre les groupes avec des espaces
                            $numeroTelephoneFormate = implode(' ', $groupes);

                            return $numeroTelephoneFormate;
                        })->addClass('text-red-500'),

                    Column::make('Numéro Producteur')
                        ->format(function ($value, $column, $row) {
                            $numeroTelephone = $row->farmer->phone;
                            if (substr($numeroTelephone, 0, 3) === "225") {
                                $numeroTelephone = substr($numeroTelephone, 3); // Supprimer "225"
                            }

                            $groupes = str_split($numeroTelephone, 2);
                            // Joindre les groupes avec des espaces
                            $numeroTelephoneFormate = implode(' ', $groupes);

                            return $numeroTelephoneFormate;
                        }),
                    Column::make('Montant (FCFA)')
                        ->format(function ($value, $column, $row) {
                            return $row->purchaseItems->sum('amount');
                        }),
                    Column::make('Effectué par:')
                        ->format(function ($value, $column, $row) {
                            return $row->user ? "{$row->user->lastname} {$row->user->firstname}" : "";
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
                ->with('user')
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
                ->with('user')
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
                ->with('user')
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


        return $query;
    }
}
