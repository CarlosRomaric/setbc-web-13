<?php

namespace App\Http\Livewire\Alert;

use App\Models\User;
use App\Models\Year;
use App\Models\Alert;
use App\Models\Agribusiness;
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

class AlertActivation extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];
    public $alert;

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'alerts';

    public function exportSelected()
    {
        $queryAlertActivation = $this->query()->get();
        $this->emit('openModal', 'alert.alert-activation-excel',['queryAlertActivation'=>$queryAlertActivation]);
        //return Excel::download(new ExportExcel($data), 'document-activation-'.date('d-m-Y-H-m').'.xlsx');
    }

    public function getDataForExcel(){
        $data = [];
        foreach ($this->query()->get() as $row) {
         $data[]=[
            'Nom'=>$row->firstname,
            'Prenom'=>$row->lastname,
            'Coopérative/Acheteur'=>$row->agribusiness->sigle,
            'Téléphone Coop.'=>$row->agribusiness->phone,
            'Date Demande'=>date('d-m-Y H:i:s',strtotime($row->created_at))
         ];

        }
        return $data;
    }
    
    public function mount()
    {
        $this->alert = new Alert();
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
            Column::make('Nom','firstname')
        		->sortable(),
            Column::make('Prénom','lastname')
                ->sortable(),
            Column::make('Coopérative/Acheteur')
                ->format(function ($value, $column, $row) {
                    
                    return $row->agribusiness->sigle ?? '';
                })->sortable(),
            Column::make('Téléphone Coop.')
                ->format(function ($value, $column, $row) {
                    return $row->agribusiness->phone ?? '';
                })->sortable(),
            Column::make('Date demande')
                ->format(function ($value, $column, $row) {
                    return date('d-m-Y H:i:s',strtotime($row->created_at));
                })->sortable(),
             Column::make('Actions', 'id')
                 ->format(function($value, $column, $row) {
					
                 	$nameOne = "";
                    $linkOne = "";
                    $nameTwo = "";
                    $linkTwo = '';
                    $nameThree = "";
                    $linkThree = "";
                
                	if(auth()->user()->type="CONSEIL"){
                    	// dd($row);
	                    $nameThree = $row->is_active ==0 ? 'Activer <i class="fa fa-unlock" aria-hidden="true"></i>' : 'Désactiver <i class="fa fa-lock" aria-hidden="true"></i>';
                     	$linkThree = route('backend.users.status', ['user' => $value]);
	                    // $linkThree =  '#';
                    }
                	
                   	return view('backend.delegue.actions', compact('nameOne','nameTwo','linkTwo','nameThree','linkThree', 'row'));
                 })
        ];
    }

    public function query(): Builder
    {
        return User::query()
            ->retrievingByType()
            ->where('first_activation', '=', 0)
            ->with('agribusiness')
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('reference', 'like', '%'.$search.'%');
                $query->orWhere('lastname', 'like', '%'.$search.'%');
                $query->orWhere('firstname', 'like', '%'.$search.'%');
                $query->orWhere('email', 'like', '%'.$search.'%');
                $query->orWhere('phone', 'like', '%'.$search.'%');
                $query->orWhere('username', 'like', '%'.$search.'%');
                $query->orWhereHas('agribusiness', function($query, $search){
                    $query->where('sigle', 'like', '%'.$search.'%');
                });
            })->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
    }

    
}
