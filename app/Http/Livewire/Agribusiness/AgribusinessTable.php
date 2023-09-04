<?php

namespace App\Http\Livewire\Agribusiness;

use App\Models\Agribusiness;
use App\Models\Permission;
use App\Models\Stock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class AgribusinessTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'name' => 'Nom',
        'sigle' => 'Sigle',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $pageName = 'agribusinesses';

    public function exportSelected()
    {
        return Excel::download(new ExportExcel($this->query()->get()), 'document-'.date('d-m-Y-H-m').'.xlsx');
    }

    public function getDataForExcel(){
        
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
            DB::table($this->pageName)
                ->whereIn('id', $this->selectedKeys())
                ->delete();
        }

        $this->resetAll();
    }

    public function columns(): array
    {
        return [
            Column::make('Identifiant', 'reference')
                ->format(function ($value, $column, $row) {
                    // return Agribusiness::agribusinessBuyQuery($value);
                	$data = "<b>$value</b>";
                	return view('backend.actions.html', compact('data'));
                })
                ->sortable(),
            Column::make('Raison sociale (DR-DD)')
                ->format(function ($value, $column, $row) {
                	$data = '<div class="flex flex-row text-cent">
                        <div class="flex flex-col px">
                            <div class="text-md font-bolder"><b>'.$row->sigle.'</b></div>
                            <div class="text-md font-bolder" style="font-size:12px"><b>'.$row->delegation->delegation_name.' - '.$row->departement.'</b></div>
                        </div>
                    </div>';
                	return view('backend.actions.html', compact('data'));
                })
                ->sortable(),
                Column::make('Contact', 'phone')
                ->format(function($value, $column, $row){
                    return view('backend.user.phone-splitter', compact('row'));
                }),
            Column::make('Qté en stock (Kg)', 'id')
                ->format(function ($value, $column, $row) {
                	$data = "<b>".format_amount(Stock::agribusinessVerifiedStockQuery($value))."</b>";
                	return view('backend.actions.html', compact('data'));
                }),
            Column::make('Qté achetée (Kg)', 'id')
                ->format(function ($value, $column, $row) {
                	$data = "<b>".format_amount(Agribusiness::agribusinessBuyQuery($value))."</b>";
                	return view('backend.actions.html', compact('data'));
                }),
            Column::make('Action(s)', 'id')
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "";
                    $linkTwo = "";
                    $nameThree = "";
                    $linkThree = "";
                         
                    if(auth()->user()->type=='CONSEIL'){
                        
                        $nameTwo = "Consulter le tableau de bord";
                        $linkTwo =  "/cooperatives/$value/show";
	                    // $nameThree = $row->status==0 ? 'Activer <i class="fa fa-unlock" aria-hidden="true"></i>' : 'Désactiver <i class="fa fa-lock" aria-hidden="true"></i>';
                     	// $linkThree = route('backend.agribusinesses.status', ['agribusiness' => $value]);
	                    // $linkThree =  '#';
                    	
                    }
                    if (Gate::check('COOPERATIVE EDITION')) {
                        $nameOne = "Modifier";
                        return view('backend.agribusiness.actions', compact(['nameOne','nameTwo','linkTwo','nameThree','linkThree'], 'row'));
                    }else{
                        return view('backend.agribusiness.actions', compact(['nameTwo','linkTwo','nameThree','linkThree'], 'row'));
                    }
                           
                    return null;
                })
        ];
    }

    public function query(): Builder
    {
        
        $this->delegation_id = session()->get('delegation_id');
    
    	$this->delegation_id = is_null($this->delegation_id)==true ? auth()->user()->delegation_id : $this->delegation_id ;
    
        if((auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) && is_null($this->delegation_id) || $this->delegation_id==""):
			
            return Agribusiness::query()
                ->orderByDesc('created_at')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where('name', 'like', '%'.$search.'%');
                    $query->orWhere('sigle', 'like', '%'.$search.'%');
                    $query->orWhere('address', 'like', '%'.$search.'%');
                    $query->orWhere('sms_amount', 'like', '%'.$search.'%');
                });
        else:
            
            return Agribusiness::query()
                ->orderByDesc('created_at')
                ->where('delegation_id', '=', $this->delegation_id)
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where('name', 'like', '%'.$search.'%');
                    $query->orWhere('sigle', 'like', '%'.$search.'%');
                    $query->orWhere('address', 'like', '%'.$search.'%');
                    $query->orWhere('sms_amount', 'like', '%'.$search.'%');
                });
        endif;
    }
}
