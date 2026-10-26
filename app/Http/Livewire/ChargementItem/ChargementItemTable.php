<?php

namespace App\Http\Livewire\ChargementItem;

use Log;
use App\Models\Lot;
use App\Models\Year;
use App\Models\ChargementItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class ChargementItemTable extends DataTableComponent
{
    use LivewireAlert;
    public $referenceChargement;

    /**
     * Le chargement affiché, FIGÉ à l'ouverture de la page.
     *
     * ⚠️ POURQUOI NE PAS RELIRE LA SESSION AU MOMENT DE L'EXPORT.
     *
     * ChargementItemController range l'identifiant dans UNE case de session,
     * partagée par tous les onglets du navigateur. Un utilisateur qui ouvre le
     * chargement A, puis le chargement B dans un second onglet, et revient
     * exporter depuis le premier, recevait le contenu de B sous le nom de A.
     * Lu une fois au montage, l'identifiant reste celui de la page affichée.
     */
    public $chargementId;

    protected $listeners = [
        'refreshList'   => 'query',
        'triggerExport' => 'exportSelected',
    ];
    public $lot;

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [];

    protected string $tableName = 'lots';

    public function exportSelected()
    {
        $queryChargementItem = [


            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
            'chargement_id' => $this->chargementId
        ];

        $this->emit('openModal', 'chargement-item.chargement-item-excel',['queryChargementItem'=>$queryChargementItem, 'referenceChargement'=>$this->referenceChargement]);

    }



    public function mount()
    {
        $this->lot = new Lot();
        $this->chargementId = session()->get('chargement_id');
    }

    public function filters():array
    {
        return [
            'start_date'=>Filter::make('Date de début')
                                ->date([

                                ]),
            'end_date'=>Filter::make('Date de fin')
                              ->date([

                            ])
        ];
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
            //  Column::make('Magasin','storage_id')

            // ->format(function ($value, $column, $row) {
            //     //dd($row);
            //     return $row->storage->name.' '.$row->storage->description;
            //  }),
            Column::make('Quantité chargée (kg)','weight'),
            Column::make('Producteur')
            ->format(function ($value, $column, $row) {
                 return view('backend.chargement.producteur', compact('row'));
                //return $row->sealed->purchaseItem->first()->purchase->farmer->lastname.' '.$row->sealed->purchaseItem->first()->purchase->farmer->firstname;

            }),
            Column::make('scelle')
            ->format(function ($value, $column, $row) {

                return $row->sealed->code;

            }),
            Column::make('Magasinier')
            ->format(function ($value, $column, $row) {
                //dump($row);
                return $row->user->firstname.' '.$row->user->lastname;
            }),

            Column::make('Delegue')
            ->format(function ($value, $column, $row) {
                //dd($row);
                return $row->sealed->purchaseItem->first()->purchase->user->lastname.' '.$row->sealed->purchaseItem->first()->purchase->user->firstname;
            }),

            Column::make('Date','')
            ->format(function ($value, $column, $row) {
                return date("d-m-Y",strtotime($row->created_at));
            })
        ];

    }

    public function query(): Builder
    {


                $chargementItem = ChargementItem::query()
                ->with('sealed', 'user')
                ->orderByDesc('created_at')
                ->where('chargement_id', '=', $this->chargementId)
                ->whereHas('user', function ($q) {
                    $q->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
                })
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function ($query) use ($search) {
                        $query->where('weight','like','%'.$search.'%');
                        $query->orWhereHas('sealed', function ($q) use ($search) {
                            $q->where('code', 'like', '%' . $search . '%');
                        })
                        ->orWhereHas('user', function ($q) use ($search) {
                            $q->where('lastname', 'like', '%' . $search . '%')
                                ->orWhere('firstname', 'like', '%' . $search . '%');
                        })
                        ->orWhereHas('sealed.purchaseItem.purchase.farmer', function ($q) use ($search) {
                            $q->where('lastname', 'like', '%' . $search . '%')
                                ->orWhere('firstname', 'like', '%' . $search . '%');
                        })
                        ->orWhereHas('sealed.purchaseItem.purchase.user', function ($q) use ($search) {
                            $q->where('lastname', 'like', '%' . $search . '%')
                                ->orWhere('firstname', 'like', '%' . $search . '%');
                         });
                    });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });

                // $chargementItem = ChargementItem::query()
                // ->with('sealed', 'user')
                // ->orderByDesc('created_at')
                // ->where('chargement_id', '=', session()->get('chargement_id'))
                // ->whereHas('user', function ($q) {
                //     $q->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
                // })
                // ->when($this->getFilter('search'), function ($query, $search) {
                //     $query->where(function ($query) use ($search) {
                //         $searchTerm = '%' . $search . '%';
                //         $caseInsensitiveCollation = 'utf8mb4_general_ci';

                //         $query->whereHas('sealed', function ($q) use ($searchTerm, $caseInsensitiveCollation) {
                //             $q->where('code', 'LIKE', $searchTerm . ' COLLATE ' . $caseInsensitiveCollation);
                //         })
                //             ->orWhereHas('user', function ($q) use ($searchTerm, $caseInsensitiveCollation) {
                //                 $q->where('lastname', 'LIKE', $searchTerm . ' COLLATE ' . $caseInsensitiveCollation)
                //                     ->orWhere('firstname', 'LIKE', $searchTerm . ' COLLATE ' . $caseInsensitiveCollation);
                //             })
                //             ->orWhereHas('sealed.purchaseItem.purchase.farmer', function ($q) use ($searchTerm, $caseInsensitiveCollation) {
                //                 $q->where('lastname', 'LIKE', $searchTerm . ' COLLATE ' . $caseInsensitiveCollation)
                //                     ->orWhere('firstname', 'LIKE', $searchTerm . ' COLLATE ' . $caseInsensitiveCollation);
                //             })
                //             ->orWhereHas('sealed.purchaseItem.purchase.user', function ($q) use ($searchTerm, $caseInsensitiveCollation) {
                //                 $q->where('lastname', 'LIKE', $searchTerm . ' COLLATE ' . $caseInsensitiveCollation)
                //                     ->orWhere('firstname', 'LIKE', $searchTerm . ' COLLATE ' . $caseInsensitiveCollation);
                //             });
                //     });
                // });


                return $chargementItem;
            // }
        //}

    }

    public function revertDate($date){
        $date = explode('-',$date);

        return implode('-',array_reverse($date));
    }

}
