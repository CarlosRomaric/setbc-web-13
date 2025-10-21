<?php

namespace App\Http\Livewire\Delegation;

use App\Models\Delegation;
use App\Models\Lot;
use App\Models\Year;
use App\Models\Agribusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Filter;

class DelegationTable extends DataTableComponent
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

    protected string $tableName = 'delegations';

    public function exportSelected()
    {  
        $queryDelegation = [
            'ids' => $this->selectedKeys(),
            'search' => $this->getFilter('search'),
            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id()
        ];
        
        $this->emit('openModal', 'delegation.delegation-excel', ['queryDelegation' => $queryDelegation]);
    }

    public function getDataForExcel(){

        $data = [];
        foreach ($this->query()->get() as  $row) {
            $numeroTelephone =  $row->manager_phone;
            // Diviser la chaîne de caractères en groupes de deux chiffres
            $groupes = str_split($numeroTelephone, 2);
           
             // Joindre les groupes avec des espaces
            $numeroTelephoneFormate = implode(' ', $groupes);
            //$data = "<b>$numeroTelephoneFormate</b>";
             $data[] = [
                'Délégation'=>$row->delegation_name,
                'Nom responsable'=>$row->manager_lastname,
                'Prenom(s) responsable'=>$row->manager_firstname,
                'Contact du responsable'=>$numeroTelephoneFormate,
               ];
        }
        

        return $data;
        
    }
    
    public function mount()
    {
        $this->lot = new Lot();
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

    public function columns(): array
    {
        return [
            Column::make('Délégation','delegation_name')
        		->format(function ($value, $column, $row) {
                
                	$data = "<b>$row->delegation_name</b>";
                	return view('backend.actions.html', compact('data'));
                })
                ->sortable(),
            Column::make('Nom responsable','manager_lastname')
        		->format(function ($value, $column, $row) {
                
                	$data = "<b>$row->manager_lastname</b>";
                	return view('backend.actions.html', compact('data'));
                })
                ->sortable(),
            Column::make('Prenom(s) responsable','manager_firstname')
        		->format(function ($value, $column, $row) {
                
                	$data = "<b>$row->manager_firstname</b>";
                	return view('backend.actions.html', compact('data'));
                })
                ->sortable(),
            Column::make('Contact du responsable','manager_phone')
        		->format(function ($value, $column, $row) {
                    $numeroTelephone =  $row->manager_phone;
                    // Diviser la chaîne de caractères en groupes de deux chiffres
                    $groupes = str_split($numeroTelephone, 2);
                   
                     // Joindre les groupes avec des espaces
                    $numeroTelephoneFormate = implode(' ', $groupes);
                	$data = "<b>$numeroTelephoneFormate</b>";
                	return view('backend.actions.html', compact('data'));
                })
                ->sortable(),

                
            //Column::make('Email du reponsable','manager_email')
              //  ->sortable(),
            Column::make('Action(s)', 'id')
                ->format(function($value, $column, $row) {

                    $nameOne = "";
                    $nameTwo = "";
                    $nameThree = "";
                    $linkOne = "";
                    $linkTwo = "";
                    $linkThree = "";
                  

                    // $nameOne = "Modifier";
                    $nameThree = "informations simbox";
                    $nameTwo = "Consulter la liste des Coopératives";
                    $linkTwo = route('backend.agribusinesses.delegation', ['delegation' => $value]);
                    $linkThree = route('backend.simbox.index', ['delegation' => $value]);

                    return view('backend.delegation.actions', compact('nameOne', 'nameTwo', 'linkTwo','nameThree', 'linkThree', 'row'));
                })->addClass('text-center')

        ];
    }

    public function query(): Builder
    {
        
       return Delegation::query()
        ->orderByDesc('delegation_name')
        ->when($this->getFilter('search'), function ($query, $search) {
            $query->where('delegation_name', 'like', '%'.$search.'%');
            $query->where('manager_firstname', 'like', '%'.$search.'%');
            $query->where('manager_lastname', 'like', '%'.$search.'%');
            $query->where('manager_phone', 'like', '%'.$search.'%');
        })->when($this->getFilter('start_date'), function ($query, $startDate) {
            $query->whereDate('created_at', '>=', $startDate);
        })->when($this->getFilter('end_date'), function ($query, $endDate) {
            $query->whereDate('created_at', '<=', $endDate);
        });
    }
}
