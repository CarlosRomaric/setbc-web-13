<?php

namespace App\Http\Livewire\ChargementItem;

use App\Models\Lot;
use App\Models\Year;
use App\Models\ChargementItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Log;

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
               
                $chargementItem =  ChargementItem::query()
                    ->with('sealed')
                    ->orderByDesc('created_at')
                    //->where('user_id','=',auth()->user()->id)
                    ->where('chargement_id','=',session()->get('chargement_id'))
                    ->when($this->getFilter('search'), function ($query, $search) {
                        $query->whereHas('sealed',function($q) use($search) {
                            $q->where('code','like',"%".$search."%");
                        });

                        // return $row->sealed->purchaseItem->first()->purchase->farmer->lastname.' '.$row->sealed->purchaseItem->first()->purchase->farmer->firstname;



                        $query->orWhereHas('sealed',function($q) use($search) {
                            $q->whereHas('purchaseItem',function($q) use($search){
                                $q->whereHas('purchase',function($q) use($search){
                                    $q->whereHas('farmer',function($q)use($search){
                                        $q->where('lastname','like','%'.$search.'%');
                                        $q->orWhere('firstname','like','%'.$search.'%');

                                    });
                                });
                            });
                        });


                    });
                   
                return $chargementItem;
            // }
        //}
            
    }

    public function revertDate($date){
        $date = explode('-',$date);

        return implode('-',array_reverse($date));
    }
    
}
