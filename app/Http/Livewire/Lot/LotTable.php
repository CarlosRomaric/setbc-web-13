<?php

namespace App\Http\Livewire\Lot;

use App\Models\Lot;
use App\Models\Year;
use App\Models\Agribusiness;
use App\Models\Departement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class LotTable extends DataTableComponent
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
        return Excel::download(new ExportExcel($this->query()->get()), 'document-'.date('d-m-Y-H-m').'.xlsx');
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

    public function columns(): array
    {
        return [
            Column::make('N° Lot', 'num'),
//             Column::make('Date de commande','created_at')
//                 ->format(function ($value, $column, $row) {

//                     return date('d-m-Y H:i:s',strtotime($row->created_at));

//                 })
//                 ->sortable(),
            Column::make('Département')
                ->format(function ($value, $column, $row) {

                	$departement =  Departement::where('id','=',$row->departement_id)->first();
                    return $departement->name ?? '';

                }),
            Column::make('Restant / Total')
                ->format(function ($value, $column, $row) {
                    
                    $used = DB::table('sealeds')
                    ->where('lot_id', '=', $row->id)
                    ->where('statut', '=', 'USED')
                    ->get()->count();

                    return ($row->number - $used).'/'.$row->number;
                }),
            // Column::make('Statut')
            //     ->format(function ($value, $column, $row) {

            //         $state = $row->state=="PENDING" ? 'Commande en cours'  : 'Réceptionné';
            //     	$state = $row->state=="DISTRIBUTED" ? 'Distribué' : $state;
                
            //     	return $state;
            //     }),
            //  Column::make('Actions', 'id')
            //      ->format(function($value, $column, $row) {

            //          $nameOne = '';
            //          $linkOne = '';

            //          if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()){
            //          	if($row->state=='PENDING'):

            //             	 $nameOne = "Valider la réception <i class='fa fa-check' ></i>";
            //              	$linkOne = route('backend.lots.received', ['lot' => $value]);

	        //              elseif($row->state=='RECEIVED'):	

    	    //                  $nameOne = "Valider la distribution <i class='fa fa-check' ></i>";
        	//                  $linkOne = route('backend.lots.distributed', ['lot' => $value]);
            // 	         endif;
            //          }
                 
            //         return view('backend.lot.actions', compact('nameOne', 'linkOne', 'row'));
            //      })
            // Column::make('Non Utilisé')
            //     ->format(function ($value, $column, $row) {
                    
            //         return DB::table('sealeds')
            //         ->where('lot_id', '=', $row->id)
            //         ->where('statut', '=', 'NO USED')
            //         ->get()->count();
            //     })
            // ->sortable(),
            // Column::make('Actions', 'id')
            //     ->format(function($value, $column, $row) {

            //         $nameOne = '';
            //         $linkOne = '';

            //         if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()):

            //             // $nameOne = "Imprimer les scéllés";
            //             $nameOne = "";
            //             $linkOne = route('backend.lots.print', ['lot' => $value]);
                    
            //         endif;

            //         $nameTwo = "Détails";
            //         // $linkTwo = route('backend.lots.sealeds', ['lot' => $value]);
            //         $linkTwo ='';

            //         return view('backend.lot.actions', compact('nameTwo', 'linkTwo','nameOne', 'linkOne', 'row'));
            //     })
        ];
    }

    public function query(): Builder
    {
    	global $delegation_id;
    	$delegation_id = is_null(auth()->user()->agribusiness)==true ? null : auth()->user()->agribusiness->delegation->id;
        
        if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()):

            return Lot::query()
                ->with(['delegation'])
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->whereHas('delegation', function ($query) use ($search) {
                        $query->where('delegation_name', 'like', '%'.$search.'%');
                    });
                });
        else:
            return Lot::query()
                ->with(['delegation'])
                ->whereHas('delegation', function ($query) {
                	global $delegation_id;
                    $query->where('delegation_id', '=', $delegation_id);
                })
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->whereHas('delegation', function ($query) use ($search) {
                        $query->where('delegation_name', 'like', '%'.$search.'%');
                    });
                });
        endif;
    }
}
