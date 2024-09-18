<?php

namespace App\Http\Livewire\Year;

use App\Models\Year;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class YearTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'name' => 'Année',
        'price' => 'Prix bord champ (FCFA)',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'years';

    public function exportSelected()
    {
        $queryYear= $this->query()->get();
        $this->emit('openModal', 'year.year-excel',['queryYear'=>$queryYear]);
        $data = $this->getDataForExport();
        //dd($data);
        //return Excel::download(new ExportExcel($data), 'document-campagne'.date('d-m-Y-H-m').'.xlsx');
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

    public function getDataForExport()
    {
        $data = [];
        
        foreach ($this->query()->get() as $row) {
            $state = '';
            if($row->state==1){
                $state =  'En cours';
            }
            if($row->state==3){
                $state =  'Clôturé';
            }
            if($row->state==0){
                $state =  "En attende d'activation";
            }
            $start = date('d-m-Y',strtotime($row->year_start_at));
            $end = date('d-m-Y',strtotime($row->year_end_at));

            $dataQuantityAttentue = 0;

            if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()):
                foreach($row->quotaFarmers()->get() as $quota_farmer) {
                    $dataQuantityAttentue += $quota_farmer->quota;
                }
            else:
                if (!is_null(auth()->user()->agribusiness)) {
                    foreach(auth()->user()->agribusiness->farmers()->get() as $farmer) {
                        $dataQuantityAttentue += $farmer->QuotaFarmers->where('year_id',$row->id)->first()->quota ?? 0;
                    }
                }
            endif;

            if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
                $dataQuantityAchete = $row->purchases->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
                }, 0);

            } elseif(auth()->user()->type == 'DELEGATION') {

                $dataQuantityAchete = auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) use ($row)  {
                    return $total + $agribusiness->users->reduce(function ($total, $users) use ($row) {
                        return $total + $users->purchases()->where('year_id',$row->id)->get()->reduce(function ($total, $purchase) {
                            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                return $t + $item->weight;
                            }, 0));
                        }, 0);
                    }, 0);
                }, 0);

            } else {

                $dataQuantityAchete = auth()->user()->agribusiness->users->reduce(function ($total, $users) use ($row) {
                    return $total + $users->purchases()->where('year_id',$row->id)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                }, 0);
            }
            

            $data[] = [
                'Spéculation' => $row->speculation->speculation_name,  // Remplacez cette ligne par la logique appropriée pour obtenir le nom complet du fermier
                'Campagne' => $row->name.' '.$row->type. ' - '.$state,
                'Péridoe' => ' Du'.$start. ' -  Au '.$end,
                'Quantité attendue (KG)'=>format_double($dataQuantityAttentue),
                'Quantitée achetée (KG)'=>format_double($dataQuantityAchete),
                'Prix bord champ'=>$row->price
                // Ajoutez d'autres colonnes ici si nécessaire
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
        if (auth()->user()->type == "COOPERATIVE"|| auth()->user()->type == "COOPERATIVE-SUPERVISEUR" || auth()->user()->type == "ADG") {
            return [
                Column::make('Produit')
                    ->format(function($value, $column, $row) {
                        //dump($row);
                        return $row->speculation->speculation_name;

                    }),
                Column::make('Campagne')
                    ->format(function($value, $column, $row) {
                        $state = '';
                        if($row->state==1){
                            $state =  'En cours';
                        }
                        if($row->state==3){
                            $state =  'Clôturé';
                        }
                        if($row->state==0){
                            $state =  "En attende d'activation";
                        }

                        $data = '<div class="flex flex-row text-cent">
                            <div class="flex flex-col px">
                                <div class="text-md font-bold">'.$row->name.'</div>
                                <div class="text-md font-bold" style="font-size:12px">('.$row->type.' - '.$state.')</div>
                            </div>
                        </div>';

                        return view('backend.actions.html', compact('data'));
                    }),
                Column::make('Période')
                    ->format(function($value, $column, $row) {

                        $start = date('d-m-Y',strtotime($row->year_start_at));
                        $end = date('d-m-Y',strtotime($row->year_end_at));

                        $data = '<div class="flex flex-row text-cent">
                            <div class="flex flex-col px">
                                <div class="text-md font-bolder">Du <b>'.$start.'</b></div>
                                <div class="text-md font-bolder">Au <b>'.$end.'</b></div>
                            </div>
                        </div>';

                        return view('backend.actions.html', compact('data'));
                    }),
                Column::make('Quantité attendue (KG)')
                    ->format(function($value, $column, $row) {

                        $data = 0;

                        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()):
                            foreach($row->quotaFarmers()->get() as $quota_farmer) {
                                $data += $quota_farmer->quota;
                            }
                        else:
                            if (!is_null(auth()->user()->agribusiness)) {
                                foreach(auth()->user()->agribusiness->farmers()->get() as $farmer) {
                                    $data += $farmer->QuotaFarmers->where('year_id',$row->id)->first()->quota ?? 0;
                                }
                            }
                        endif;

                        $data = '<b>'.format_double($data).'</b>';

                        return view('backend.actions.html', compact('data'));
                    }),
                Column::make('Quantité achetée (KG)')
                    ->format(function($value, $column, $row) {

                        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
                            $data = $row->purchases->reduce(function ($total, $purchase) {
                                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                    return $t + $item->weight;
                                }, 0));
                            }, 0);

                        } elseif(auth()->user()->type == 'DELEGATION') {

                            $data = auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) use ($row)  {
                                return $total + $agribusiness->users->reduce(function ($total, $users) use ($row) {
                                    return $total + $users->purchases()->where('year_id',$row->id)->get()->reduce(function ($total, $purchase) {
                                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                            return $t + $item->weight;
                                        }, 0));
                                    }, 0);
                                }, 0);
                            }, 0);

                        } else {

                            $data = auth()->user()->agribusiness->users->reduce(function ($total, $users) use ($row) {
                                return $total + $users->purchases()->where('year_id',$row->id)->get()->reduce(function ($total, $purchase) {
                                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                        return $t + $item->weight;
                                    }, 0));
                                }, 0);
                            }, 0);
                        }

                        $data = format_double($data);
                        return view('backend.actions.html', compact('data'));
                    }),
                //Column::make('Potentiel de production (kg/HA)','yield')
                   // ->sortable(),
                Column::make('Prix Bord Champ (FCFA/KG)', 'price')
                    ->format(function($value, $column, $row) {
                        $data = '<b>'.format_double($row->price).'</b>';
                        return view('backend.actions.html', compact('data'));
                    }),

                Column::make('Action')
                ->format(function($value, $column, $row) {
                    $linkTwo = route('backend.years.show', [$row->id]);
                    
                    $data = [
                        'linkTwo'=>$linkTwo,
                        'nameTwo'=>'Consulter'
                    ];
                    return view('backend.actions.buttons', $data);
                }),
            ];
        }else{
            return [
                Column::make('Produit')
                    ->format(function($value, $column, $row) {
                        return $row->speculation->speculation_name;
                    }),
                Column::make('Campagne')
                    ->format(function($value, $column, $row) {
                        $state = '';
                        if($row->state==1){
                            $state =  'En cours';
                        }
                        if($row->state==3){
                            $state =  'Clôturé';
                        }
                        if($row->state==0){
                            $state =  "En attende d'activation";
                        }

                        $data = '<div class="flex flex-row text-cent">
                            <div class="flex flex-col px">
                                <div class="text-md font-bold">'.$row->name.'</div>
                                <div class="text-md font-bold" style="font-size:12px">('.$row->type.' - '.$state.')</div>
                            </div>
                        </div>';

                        return view('backend.actions.html', compact('data'));
                    }),
                Column::make('Période')
                    ->format(function($value, $column, $row) {

                        $start = date('d-m-Y',strtotime($row->year_start_at));
                        $end = date('d-m-Y',strtotime($row->year_end_at));

                        $data = '<div class="flex flex-row text-cent">
                            <div class="flex flex-col px">
                                <div class="text-md font-bolder">Du <b>'.$start.'</b></div>
                                <div class="text-md font-bolder">Au <b>'.$end.'</b></div>
                            </div>
                        </div>';

                        return view('backend.actions.html', compact('data'));
                    }),
                Column::make('Quantité attendue (KG)')
                    ->format(function($value, $column, $row) {

                        $data = 0;

                        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()):
                            foreach($row->quotaFarmers()->get() as $quota_farmer) {
                                $data += $quota_farmer->quota;
                            }
                        else:
                            if (!is_null(auth()->user()->agribusiness)) {
                                foreach(auth()->user()->agribusiness->farmers()->get() as $farmer) {
                                    $data += $farmer->QuotaFarmers->where('year_id',$row->id)->first()->quota ?? 0;
                                }
                            }
                        endif;

                        $data = '<b>'.format_double($data).'</b>';

                        return view('backend.actions.html', compact('data'));
                    }),
                Column::make('Quantité achetée (KG)')
                    ->format(function($value, $column, $row) {
                        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
                            $data = $row->purchases->reduce(function ($total, $purchase) {
                                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                    return $t + $item->weight;
                                }, 0));
                            }, 0);

                        } elseif(auth()->user()->type == 'DELEGATION') {

                            $data = auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) use ($row)  {
                                return $total + $agribusiness->users->reduce(function ($total, $users) use ($row) {
                                    return $total + $users->purchases()->where('year_id',$row->id)->get()->reduce(function ($total, $purchase) {
                                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                            return $t + $item->weight;
                                        }, 0));
                                    }, 0);
                                }, 0);
                            }, 0);

                        } else {

                            $data = auth()->user()->agribusiness->users->reduce(function ($total, $users) use ($row) {
                                return $total + $users->purchases()->where('year_id',$row->id)->get()->reduce(function ($total, $purchase) {
                                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                        return $t + $item->weight;
                                    }, 0));
                                }, 0);
                            }, 0);
                        }

                        $data = format_double($data);
                        return view('backend.actions.html', compact('data'));
                    }),
                //Column::make('Potentiel de production (kg/HA)','yield')
                   // ->sortable(),
                Column::make('Prix Bord Champ (FCFA/KG)', 'price')
                    ->format(function($value, $column, $row) {
                        $data = '<b>'.format_double($row->price).'</b>';
                        return view('backend.actions.html', compact('data'));
                    }),
                Column::make('Action(s)', 'id')
                    ->format(function($value, $column, $row) {
                       /*
                        if (Gate::check('CAMPAGNE EDITION')) {
                            $linkOne = "";
                            $nameTwo = "";
                            $linkTwo = "";
                            $nameOne = "";
                            $linkThree = "";
                            $nameThree = "Consulter";

                            if (Gate::check('ACTIVE CAMPAGNE')) {
                                if ($row->state == 0) {
                                    $nameTwo = "Activer";
                                    $linkTwo = route('backend.years.activer', ['year' => $value]);
                                }
                            }

                            if ($row->state == 0):
                                $nameOne = "Modifier";
                            endif;

                            //return view('backend.year.actions', compact('linkOne','nameOne','linkTwo','nameTwo','linkThree','nameThree', 'row'));
                            
                        }
                        return null;
                        */
                        $linkTwo = route('backend.years.show', [$row->id]);
                    
                        $data = [
                            'linkTwo'=>$linkTwo,
                            'nameTwo'=>'Consulter'
                        ];
                        return view('backend.actions.buttons', $data);
                    })
            ];
        }

    }

    public function query(): Builder
    {
        return Year::query()
            ->orderBy('created_at','DESC')
            ->with('speculation')
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('name', 'like', '%'.$search.'%');
                $query->orWhere('type', 'like', '%'.$search.'%');
                $query->orWhere('price', 'like', '%'.$search.'%');
                $query->orWhereHas('speculation',function($query) use ($search){
                    $query->where('speculation_name','like','%'.$search.'%');
                });
            })
            ->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
    }
}
