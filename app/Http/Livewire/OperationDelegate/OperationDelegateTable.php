<?php

namespace App\Http\Livewire\OperationDelegate;

use Livewire\Component;
use App\Models\OperationsDelegate;
use Illuminate\Database\Eloquent\Builder;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class OperationDelegateTable extends DataTableComponent
{
    protected string $tableName = 'operations_delegates';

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
               
                return format_amount((float)$row->amount).' FCFA';
            }),
            Column::make('Date','created_at')
            ->format(function($value, $column, $row){
                return date('d-m-Y H:m:i', strtotime($value));  
            }),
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

                                        $subquery->where('lastname','like','%'.$search.'%');
                                        $subquery->orWhere('firstname','like','%'.$search.'%');

                                   });
                                    $query->orWhereHas('delegue',function($subquery)use($search){

                                        $subquery->where('lastname','like','%'.$search.'%');
                                        $subquery->orWhere('firstname','like','%'.$search.'%');

                                    });

                                });
                                 
    }
}
