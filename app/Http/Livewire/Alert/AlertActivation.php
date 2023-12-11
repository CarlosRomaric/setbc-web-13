<?php

namespace App\Http\Livewire\Alert;

use App\Models\Alert;
use App\Models\User;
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
        $data = $this->getDataForExcel();
        return Excel::download(new ExportExcel($data), 'document-activation-'.date('d-m-Y-H-m').'.xlsx');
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

    public function columns(): array
    {
        return [
            Column::make('Nom','firstname')
        		->sortable(),
            Column::make('Prénom','lastname')
                ->sortable(),
            Column::make('Coopérative/Acheteur')
                ->format(function ($value, $column, $row) {
                    return $row->agribusiness->sigle;
                })->sortable(),
            Column::make('Téléphone Coop.')
                ->format(function ($value, $column, $row) {
                    return $row->agribusiness->phone;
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
            });
    }
}
