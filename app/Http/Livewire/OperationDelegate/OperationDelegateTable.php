<?php

namespace App\Http\Livewire\OperationDelegate;

use Livewire\Component;
use App\Models\OperationsDelegate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class OperationDelegateTable extends DataTableComponent
{
    protected string $tableName = 'operations_delegates';

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
    ];

    public function exportSelected()
    {
        $queryOperationDelegates = [
            'ids' => $this->selectedKeys(),
            'search' => $this->getFilter('search'),
            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id()
        ];
       
        $this->emit('openModal', 'operation-delegate.operation-delegate-excel',['queryOperationDelegates'=>$queryOperationDelegates]);
    }

    public function getDataForExcel(){
        $data = [];
        
        if($this->query()->get()->count()>0){
            foreach ($this->query()->get() as $row) {
                $data[]= [
                    'Libellé'=>$row->libelle,
                    'Initiateur'=>$row->initiator->lastname.' '.$row->initiator->firstname,
                    'Délégué'=>$row->delegue->firstname.'  '.$row->delegue->lastname,
                    'Montant (FCFA)'=>$row->amount,
                    'Date du rechargement'=>date('d-m-Y H:i:s',strtotime($row->created_at)),
                  ];
               }
        }else{
            $data[]= [
                'Libellé'=>'',
                'Initiateur'=>'',
                'Délégué'=>'',
                'Montant (FCFA)'=>'',
                'Date du rechargement'=>'',
              ];
        }
        return $data;
    }

    public function columns(): array
    {
       return [
            Column::make('Libelle','libelle')
                ->format(function($value, $column, $row){
                    return $row->libelle;
            })->addCLass('w-4 text-center'),

            Column::make('Initiateur','initiator_id')
                ->format(function($value, $column, $row){
                    return $row->initiator->firstname.' '.$row->initiator->lastname;
            }),

            Column::make('Delegue','delegue_id')
            ->format(function($value, $column, $row){
                return $row->delegue->firstname.'  '.$row->delegue->lastname;  
            }),

            Column::make('Montant (FCFA)','delegue_id')
            ->format(function($value, $column, $row){
              
                return view('backend.delegue.amount', compact('row'));
            }),
            
            Column::make('Date du rechargement','created_at')
            ->format(function($value, $column, $row){
                return date('d-m-Y H:m:i', strtotime($value));  
            }),
        ]; 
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

    public function query():Builder{
        return OperationsDelegate::query()
                    ->orderBy('created_at','DESC')
                    ->with('initiator','delegue')
                    ->whereHas('initiator',function($query){
                        $query->where('agribusiness_id','=', auth()->user()->agribusiness_id);
                    })
                    ->when($this->getFilter('search'), function ($query, $search) {

                        $query->where('amount','like','%'.$search.'%');
                        $query->orWhere('libelle','like','%'.$search.'%');

                        $query->orWhereHas('initiator',function($subquery)use($search){

                            $subquery->where('lastname','like','%'.$search.'%')
                                ->where('agribusiness_id',auth()->user()->agribusiness_id);

                            $subquery->orWhere('firstname','like','%'.$search.'%')
                                ->where('agribusiness_id',auth()->user()->agribusiness_id);

                        });

                        $query->orWhereHas('delegue',function($subquery)use($search){

                            $subquery->where('lastname','like','%'.$search.'%')
                                ->where('agribusiness_id',auth()->user()->agribusiness_id);

                            $subquery->orWhere('firstname','like','%'.$search.'%')
                                ->where('agribusiness_id',auth()->user()->agribusiness_id);

                        });

                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })
                ->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
                                 
    }
}
