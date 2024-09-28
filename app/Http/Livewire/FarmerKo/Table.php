<?php

namespace App\Http\Livewire\FarmerKo;

use App\Models\FarmerKo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class Table extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'lastname' => 'Nom',
        'firstname' => 'Prénoms',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        // 'destroySelected' => 'Suppression',
        // 'exportSelected' => 'Exporter en EXCEL',
    ];

    protected string $tableName = 'farmers_ko';

    public function exportSelected()
    {
        $data = $this->getDataForExcel();
        
        return Excel::download(new ExportExcel($data), 'document-liste-des-producteurs'.date('d-m-Y-H-m').'.xlsx');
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
            $this->resetAll();
        }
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
    
    public function getDataForExcel(){
        $data = [];
        foreach ($this->query()->get() as $row) {

            $data[]=[
                'Matricule'=>$row->identifier,
                'Producteur'=> $row->civility.' '.$row->lastname.' '.$row->firstname.' '.$row->phone,
                'Ancien/Autre numéro'=>$row->older_phone,
                'Date de naissance'=>custom_date($row->birthday)." ".$row->birth_place,
                'Département/Délégation'=>`$row->agribusiness ? $row->agribusiness->departement :. '-'.$row->agribusiness && $row->agribusiness->delegation ? $row->agribusiness->delegation->delegation_name : ''`,
                'Sous préfecture'=> $row->sub_prefecture,
                'Résidence'=> $row->residence,
                
            ];
        }
        return $data;
    }

    public function columns(): array
    {
        return [
            Column::make('Matricule', 'identifier')
                ->format(function ($identifier, $column, $row) {
                    return $identifier;
                }),
            Column::make('Producteur', 'lastname')
                ->format(function ($value, $column, $row) {
                    return view('backend.farmer-ko.fullname', compact('row'));
                })
                ->sortable(),
            Column::make('Ancien/Autre numéro', 'older_phone')
                ->format(function ($olderPhone, $column, $row) {
                    return $olderPhone;
                }),
            Column::make('Date de naissance', 'birthday')
                ->format(function ($birthday, $column, $row) {
                    //return custom_date($birthday)."<br>".$row->birth_place;
                    return date('Y-m-d', strtotime($birthday))."<br>".$row->birth_place;
                })->asHtml(),
            Column::make('Département/Délégation')
                ->format(function ($value, $column, $row) {
                	return view('backend.farmer.department', compact('row'));
                }),
            Column::make('Sous préfecture', 'sub_prefecture')
                ->format(function ($subPrefecture, $column, $row) {
                    return $subPrefecture;
                }),
            Column::make('Résidence', 'residence')
                ->format(function ($residence, $column, $row) {
                    return $residence;
                }),
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $nameTwo = "";
                    $linkTwo = "";

                    if (Gate::check('PRODUCTEUR EDITION')) {
                        $nameOne = "Modifier";
                    }

                    if (Gate::check('PRODUCTEUR DETAIL')) {
                        $nameTwo = "Détail";
                    }

                    return view('backend.farmer-ko.actions', compact('nameOne', 'nameTwo', 'row'));
                })
        ];
    }

    public function query(): Builder
    {
        return FarmerKo::query()
            ->orderByDesc('created_at')
            ->latest()
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('identifier', 'like', '%'.$search.'%');
                $query->orWhere('lastname', 'like', '%'.$search.'%');
                $query->orWhere('firstname', 'like', '%'.$search.'%');
                $query->orWhere('civility', 'like', '%'.$search.'%');
                $query->orWhere('phone', 'like', '%'.$search.'%');
                $query->orWhere('older_phone', 'like', '%'.$search.'%');
                $query->orWhere('other_phone', 'like', '%'.$search.'%');
                $query->orWhere('birthday', 'like', '%'.$search.'%');
                $query->orWhere('birth_place', 'like', '%'.$search.'%');
                $query->orWhere('residence', 'like', '%'.$search.'%');
                $query->orWhere('delegation', 'like', '%'.$search.'%');
                $query->orWhere('departement', 'like', '%'.$search.'%');
                $query->orWhere('sub_prefecture', 'like', '%'.$search.'%');
            })->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
    }
}
