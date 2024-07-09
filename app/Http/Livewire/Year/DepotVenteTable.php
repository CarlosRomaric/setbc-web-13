<?php

namespace App\Http\Livewire\Year;

use Livewire\Component;
use App\Models\Depotvente;
use Illuminate\Database\Eloquent\Builder;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class DepotVenteTable extends  DataTableComponent
{
   public $year;

   public function columns(): array
   {
        return [
            Column::make('Réference','farmer_id')
            ->format(function($value, $column, $row){
                return $row->purchase->reference;
            })
            ->sortable()
            ->addClass('ar'),
            Column::make('producteur','farmer_id')
                ->format(function($value, $column, $row){
                    return view('backend.depot-vente.fullname', compact('row'));
                
                })
                ->sortable()
                ->addClass('ap'),
        
            Column::make('Montant à régler (FCFA)','purchase_id')
                ->format(function ($value, $column, $row) {
                    $data = format_amount($row->purchase->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->amount;
                    }, 0));

                    return view('backend.actions.html', compact('data'));
            })->addClass('am'),
            Column::make('Statut du paiement','purchase_id')
                ->format(function ($value, $column, $row) {
                if($row->status =="1"){
                    $data = "Paiement effectué";
                }else{
                    $data = "Paiement non effectué";
                }

                    return view('backend.actions.html', compact('data'));
                })
                ->addClass('as'),
            Column::make('Quantité achetée (Kg)')
                ->format(function ($value, $column, $row) {
                    $data=  $row->purchase->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->weight;
                    }, 0);
                    return view('backend.actions.html', compact('data'));
                }),
            Column::make('Date d\'echeance','date_due')
                ->format(function($value, $column, $row){
                    return view('backend.depot-vente.due_date', compact('row'));
                    
            })
            ->addClass('ad')
            ->sortable(),
            
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                        
                        $nameOne = "";
                        $nameTwo = "";
                        $linkOne = "";
                        $linkTwo = "";
                    
                        $nameOne = "Payer";
                        return view('backend.depot-vente.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'linkOne', 'row'));
                    
                })->addClass('aa')
        ];
   }

   /*
   public function query(): Builder
   {
        return Depotvente::query()
        ->latest('created_at')
        ->where('status', 0)
        ->with('farmer', 'agribusiness', 'purchase')
        ->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
        ->whereHas('purchase', function($query) {
            // Filtrer par year_id dans la relation purchase
            $query->where('year_id', $this->year->id);
        })
        ->when($this->getFilter('search'), function($query, $search) {
            $query->whereHas('farmer', function($query) use ($search) {
                $query->where('lastname', 'like', '%'.$search.'%')
                    ->orWhere('firstname', 'like', '%'.$search.'%')
                    ->orWhere('phone', 'like', '%'.$search.'%')
                    ->orWhere('civility', 'like', '%'.$search.'%');
            });
            $query->orWhereHas('purchase', function($query) use ($search) {
                $query->where('reference', 'like', '%'.$search.'%');
            });
        });
   }
    */

    public function query(): Builder
{
    return Depotvente::query()
        ->latest('created_at')
        ->where('status', 0)
        ->with('farmer', 'agribusiness', 'purchase')
        ->where('agribusiness_id', '=', auth()->user()->agribusiness_id)
        ->whereHas('purchase', function($query) {
            // Filtrer par year_id dans la relation purchase
            $query->where('year_id', $this->year->id);
        })
        ->whereHas('purchase.year', function($query) {
            // Filtrer par speculation_id dans la relation year de purchase
            $query->where('speculation_id', $this->year->speculation_id);
        })
        ->when($this->getFilter('search'), function($query, $search) {
            $query->whereHas('farmer', function($query) use ($search) {
                $query->where('lastname', 'like', '%'.$search.'%')
                    ->orWhere('firstname', 'like', '%'.$search.'%')
                    ->orWhere('phone', 'like', '%'.$search.'%')
                    ->orWhere('civility', 'like', '%'.$search.'%');
            });
            $query->orWhereHas('purchase', function($query) use ($search) {
                $query->where('reference', 'like', '%'.$search.'%');
            });
        });
}

}
