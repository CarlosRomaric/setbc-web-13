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

    protected $listeners = ['refreshList' => 'query'];
    public $lot;

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'lots';

    public function exportSelected()
    {
        $data = $this->getDataForExcel();
        return Excel::download(new ExportExcel($data), 'document-detail-chargement'.date('d-m-Y-H-m').'.xlsx');
    }

    public function getDataForExcel(){
        $data = [];
        foreach($this->query()->get() as $row){
            $data[]= [
                'Quantité chargée (kg)'=>$row->weight,
                'Producteur'=>$row->sealed->purchaseItem->first()->purchase->farmer->lastname.' '.$row->sealed->purchaseItem->first()->purchase->farmer->firstname,
                'scellé'=>' '.$row->sealed->code.'',
                'Magasinier'=> $row->user->firstname.' '.$row->user->lastname,
                'Délégué'=>$row->sealed->purchaseItem->first()->purchase->user->lastname.' '.$row->sealed->purchaseItem->first()->purchase->user->firstname,
                'Date'=>date("d-m-Y",strtotime($row->created_at)),
            ];
        }
        return $data;
    }
    
    public function mount()
    {
        $this->lot = new Lot();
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
               
                return $row->sealed->purchaseItem->first()->purchase->farmer->lastname.' '.$row->sealed->purchaseItem->first()->purchase->farmer->firstname;
                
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
        // if(auth()->user()->type=="ADG"){
           // dd(session()->get('chargement_id'), auth()->user()->id);
            // if(is_null(session()->get('chargement_id'))){
            //     $chargementItem = ChargementItem::query()
            //         ->orderByDesc('created_at')
            //         //->where('user_id','=',auth()->user()->id)
            //         ->when($this->getFilter('search'), function ($query, $search) {
            //             // $query->where('delegation_name', 'like', '%'.$search.'%');
            //         });
               
            //     return $chargementItem;
            // }else{
               
                // $chargementItem =  ChargementItem::query()
                //     ->with('sealed','user')
                //     ->orderByDesc('created_at')
                //     ->Where('chargement_id','=',session()->get('chargement_id'))
                //     ->whereHas('user', function($q){
                //         $q->where('agribusiness_id','=',auth()->user()->agribusiness_id);
                //     })
                //     ->when($this->getFilter('search'), function ($query, $search) {
                //         $query->whereHas('sealed',function($q) use($search) {
                //             $q->where('code','like',"%".$search."%");
                //         });
                //         $query->orWhereHas('user',function($q) use($search) {
                //             $q->where('lastname','like','%'.$search.'%');
                //             $q->orWhere('firstname','like','%'.$search.'%');
                //         });

                //         $query->orWhereHas('sealed.purchaseItem.purchase.farmer', function ($q) use ($search) {
                //             $q->where('lastname', 'like', '%' . $search . '%')
                //                 ->orWhere('firstname', 'like', '%' . $search . '%');
                //         });

                //         $query->orWhereHas('sealed.purchaseItem.purchase.user', function ($q) use ($search) {
                //             $q->where('lastname', 'like', '%' . $search . '%')
                //                 ->orWhere('firstname', 'like', '%' . $search . '%');
                //         });

                //         $query->orWhereHas('sealed',function($q) use($search) {
                //             $q->whereHas('purchaseItem',function($q) use($search){
                //                 $q->whereHas('purchase',function($q) use($search){
                //                     $q->whereHas('farmer',function($q)use($search){
                //                         $q->where('lastname','like','%'.$search.'%');
                //                         $q->orWhere('firstname','like','%'.$search.'%');
                //                     });
                //                 });
                //             });
                //         });

                //         $query->orWhereHas('sealed',function($q) use($search) {
                //             $q->whereHas('purchaseItem',function($q) use($search){
                //                 $q->whereHas('purchase',function($q) use($search){
                //                     $q->whereHas('user',function($q)use($search){
                //                         $q->where('lastname','like','%'.$search.'%');
                //                         $q->orWhere('firstname','like','%'.$search.'%');
                //                     });
                //                 });
                //             });
                //         });


                // });

                $chargementItem = ChargementItem::query()
                ->with('sealed', 'user')
                ->orderByDesc('created_at')
                ->where('chargement_id', '=', session()->get('chargement_id'))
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
