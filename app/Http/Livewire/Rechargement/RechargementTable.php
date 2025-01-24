<?php

namespace App\Http\Livewire\Rechargement;

use App\Models\Rechargement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Route;
use App\Jobs\ExportRechargementDataJob;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class RechargementTable extends DataTableComponent
{
    use LivewireAlert;

    public $visible="";
    public $selectedStatus;

    protected $listeners = [
      'refreshList' => 'query',
      'getStatus',
    ];

    public array $sortNames = [
        'name' => 'Année',
        'price' => 'Prix bord champ (FCFA)',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

 
   
    protected string $tableName = 'rechargements';

    public function __construct()
    {
        parent::__construct();
        $this->selectedStatus = 'tout';
    }

    public function getStatus($value){
        $this->selectedStatus = $value;
        //dd($this->selectedStatus);
    }

    public function mount()
    {
       
        $this->visible = Rechargement::where('visible','=',1)->get();
        return ($this->visible->reduce(function ($total, $item) {
            if($item->visible==1){
                $item->visible = 0;
                $item->save();
            }
        }, 0));
        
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

   
    public function exportSelected()
    {
      
        $queryRechargement = $this->query()->get(); 
        $this->emit('openModal', 'rechargement.rechargement-export-excel',['queryRechargement'=>$queryRechargement]);
      
       
    }

    public function getDataForExcel(){

        $data = [];
        if($this->query()->get()->count()>0){
            foreach ($this->query()->get() as $row) {
                if($row->status=="PENDING"){
                    $status = 'EN ATTENTE';
                }else{
                    $status = 'EFFECTUE';
                }
              $data[]= [
                'Intitule'=>$row->title,
                'Initiateur'=>$row->user->lastname.' '.$row->user->firstname,
                'Montant (FCFA)'=>$row->amount,
                'Statut'=>$status,
                'Date de la Demande'=>date('d-m-Y H:i:s',strtotime($row->created_at)),
              ];
            }
        }else{
            $data[]= [
                'Intitule'=>'',
                'Initiateur'=>'',
                'Montant (FCFA)'=>'',
                'Statut'=>'',
                'Date de la Demande'=>'',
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
        return [
            Column::make('Libelle','title')
            ->format(function($value, $column, $row){
                return view('backend.rechargement.title', compact('row'));
            })->addClass('w-64'),
           
            Column::make('Montant','amount')
                ->format(function($value, $column, $row) {
                    return format_amount($value).' FCFA';
                })
                ->sortable(),
            Column::make('Initiateur','autor')
            ->format(function($value, $column, $row) {
                //dump($row);
                //return $row->user->lastname.' '.$row->user->firstname;
                return $row->autor;
            }),

            Column::make('Statut','status')
                ->format(function($value, $column, $row) {
                   /*
                    if(isset($row->status) && ($row->status=="PENDING")){

                        $status = 'EN ATTENTE';

                    }else{

                        $status = 'TRAITE';

                    }
                        */

                    switch ($row->status) {
                        case 'PENDING':
                            $status = 'EN ATTENTE';
                           
                            break;

                        case 'TOP UP DONE':
                            $status = 'TRAITE';
                            break;
                        
                        case 'TOP UP FAILED':
                            $status = 'TRAITE';
                            break;
                        
                        default:
                            $status = 'EN ATTENTE';
                            break;
                    }

                    return $status;
                })
                ->sortable(),

            Column::make('Date de la demande','created_at')
                ->format(function($value, $column, $row) {
                    return date('Y-m-d H:i:s',strtotime($value));
                })
                ->sortable(),

            Column::make('Date de Traitement','updated_at')
                ->format(function($value, $column, $row) {
                    if($row->status<>'PENDING'){
                        return date('Y-m-d H:i:s',strtotime($value));
                    }
                })
                ->sortable(),
               
            Column::make('Pièce jointe')
                ->format(function($value, $column, $row) {

                	return view('backend.rechargement.actions', compact('row'));
                }),
        ];
    }

    public function query(): Builder
    {
            $agribusiness_id = Auth::user()->agribusiness_id;
        
            $query = Rechargement::query()
                        ->orderBy('created_at','DESC')
                        ->where(function ($query) {
                            $query
                                ->where('type', 'BANQUE')
                                ->orWhereNull('type');
                        })
                        ->with('user')
                        ->when($this->getFilter('search'), function ($query, $search){
                            $query->where(function ($query) use ($search) {
                                $query->where('title', 'like', '%'.$search.'%' )
                                      ->orWhere('amount', 'like',$search)
                                      ->orWhere('autor', 'like',  '%'.$search.'%')
                                      ->orWhereDate('created_at', '=', '%'.date('Y-m-d', strtotime($search)).'%');
                            });

                        })->when($this->getFilter('start_date'), function ($query, $startDate) {
                            $query->whereDate('created_at', '>=', $startDate);
                        })
                        ->when($this->getFilter('end_date'), function ($query, $endDate) {
                            $query->whereDate('created_at', '<=', $endDate);
                        })
                        ->whereHas('user', function($query) use ($agribusiness_id){
                            $query->where('agribusiness_id','=',$agribusiness_id);
                        });

                        if($this->selectedStatus !=='tout'){
                          if($this->selectedStatus == 'en attente'){
                            $query->where('status','PENDING');
                          }else{
                            $query->where('status','<>','PENDING');
                          }
                        }

        return $query;
    }
}
