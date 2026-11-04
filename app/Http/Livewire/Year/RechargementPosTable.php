<?php

namespace App\Http\Livewire\Year;

use App\Models\Rechargement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Route;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class RechargementPosTable extends DataTableComponent
{

    use LivewireAlert;

    public $visible="";
    public $selectedStatus;
    public $year;

    protected $listeners = [
        'refreshList' => 'query',
        'getStatus'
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

    /**
     * ⚠️ L'IDENTIFIANT LIVEWIRE EST TRANSMIS AU PARENT.
     *
     * Livewire construit chaque composant avec son identifiant : new Table($id).
     * Ce constructeur appelait le constructeur parent SANS le transmettre : le
     * parent en tirait un nouveau au hasard à chaque requête, et le composant
     * changeait d'identité d'un clic à l'autre.
     */
    public function __construct($id = null)
    {
        parent::__construct($id);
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

    public function exportSelected()
    {
        $data = $this->getDataForExcel();
        return Excel::download(new ExportExcel($data), 'document-historique-rechargement'.date('d-m-Y-H-i-s').'.xlsx');
    }

    public function getDataForExcel(){


        $data = [];
       
        if($this->query()->get()->count()>0){

        
        foreach ($this->query()->get() as $row) {
            // if($row->status=="PENDING"){
            //     $status = 'EN ATTENTE';
            // }else{
            //     $status = 'TRAITE';
            // }
          $data[]= [
            'Intitule'=>$row->title,
            'PDV'=>$row->user->lastname.' '.$row->user->firstname,
            'Montant (FCFA)'=>$row->amount,
            //'Statut'=>$status,
            'Date de la Demande'=>date('d-m-Y H:i:s',strtotime($row->created_at)),
          ];
        }
     }else{
        $data[]= [
            'Intitule'=>'',
            'PDV'=>'',
            'Montant (FCFA)'=>'',
            //'Statut'=>'',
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
            
            Column::make('Date de la demande','created_at')
                ->format(function($value, $column, $row) {
                    return view('backend.rechargement.date', compact('row'));
                   
                })
                ->sortable(),

            Column::make('REFERENCE','title')
            ->format(function($value, $column, $row){
                //return view('backend.rechargement.title', compact('row'));
                return $row->reference;
            })->addClass('w-64'),
           
            Column::make('MONTANT','amount')
                ->format(function($value, $column, $row) {
                    return format_amount($value).' FCFA';
                })
                ->sortable(),
                
            Column::make('POINT DE VENTE','autor')
                ->format(function($value, $column, $row) {
                    //dump($row);
                    //return $row->user->lastname.' '.$row->user->firstname;
                    return $row->autor;
                }),

            // Column::make('Statut','created_at')
            //     ->format(function($value, $column, $row) {
            //         //dump($row->status);
            //         if($row->status=="PENDING"){
            //             $status = 'EN ATTENTE';
            //         }else{
            //             $status = 'TRAITE';
            //         }
            //         return $status;
            //     })
            //     ->sortable(),

               
           
        ];
    }

    public function query(): Builder
    {

        $agribusiness_id = Auth::user()->agribusiness_id;

        $startDate = \Carbon\Carbon::parse($this->year->year_start_at);
        $endDate = \Carbon\Carbon::parse($this->year->year_end_at);

        $query = Rechargement::query()
            ->orderBy('created_at','DESC')
        	->where('type','=','POS')
            ->with('user')
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('autor', 'like', '%'.$search.'%');
                $query->orWhere('title', 'like', '%'.$search.'%');
                $query->orWhere('amount', 'like', $search);
                $query->orWhereDate('created_at', '=', date('Y-m-d', strtotime($search)));
            })
            ->whereHas('user', function($query) use ($agribusiness_id){
                $query->where('agribusiness_id','=',$agribusiness_id);
            })->whereBetween('created_at', [$startDate, $endDate]);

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
