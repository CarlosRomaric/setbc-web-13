<?php

namespace App\Http\Livewire\Year;

use Livewire\Component;

use App\Models\OperationsDelegate;
use Illuminate\Database\Eloquent\Builder;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class OperationDelegateTable extends DataTableComponent
{
    public $year;
    protected string $tableName = 'operations_delegates';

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

    public function query(): Builder
    {
        // Convertir les chaînes de caractères en objets Carbon
        $startDate = \Carbon\Carbon::parse($this->year->year_start_at);
        $endDate = \Carbon\Carbon::parse($this->year->year_end_at);
    
        return OperationsDelegate::query()
            ->orderBy('created_at', 'DESC')
            ->with('initiator', 'delegue')
            ->whereHas('initiator', function($query) {
                $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
            })
            ->whereBetween('created_at', [$startDate, $endDate]) // Ajouter la condition de date
            ->when($this->getFilter('search'), function ($query, $search) {

                $query->where(function ($query) use ($search) {
                    $query->where('amount', 'like', '%' . $search . '%')
                        ->orWhere('libelle', 'like', '%' . $search . '%')

                        ->orWhereHas('initiator',function($subquery)use($search){

                            $subquery->where('lastname','like','%'.$search.'%')
                                ->where('agribusiness_id',auth()->user()->agribusiness_id);

                            $subquery->orWhere('firstname','like','%'.$search.'%')
                                ->where('agribusiness_id',auth()->user()->agribusiness_id);

                        })

                        ->orWhereHas('delegue',function($subquery)use($search){

                            $subquery->where('lastname','like','%'.$search.'%')
                                ->where('agribusiness_id',auth()->user()->agribusiness_id);

                            $subquery->orWhere('firstname','like','%'.$search.'%')
                                ->where('agribusiness_id',auth()->user()->agribusiness_id);

                        });
                });
            })->when($this->getFilter('start_date'), function ($query, $start_Date) {
                $query->whereDate('created_at', '>=', $start_Date);
            })
            ->when($this->getFilter('end_date'), function ($query, $end_Date) {
                $query->whereDate('created_at', '<=', $end_Date);
            });
    }
    
}

