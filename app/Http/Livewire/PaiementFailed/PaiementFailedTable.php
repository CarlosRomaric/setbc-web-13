<?php

namespace App\Http\Livewire\PaiementFailed;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\PaiementFailed;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class PaiementFailedTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'created_at' => 'Date',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
    ];

    protected string $tableName = 'paiement_failed';

    public function exportSelected()
    {
        return Excel::download(new ExportExcel($this->query()->get()), 'document-'.date('d-m-Y-H-m').'.xlsx');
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
        if (auth()->user()->type=="AUTRES") {
            return [
                Column::make('Date')
                   ->format(function($value, $column, $row) {
                       return date_format_fr($row->created_at); 
                   }),
               Column::make('Reference', 'reference'),
               Column::make('Mode de paiement', 'type')
                  ->format(function($value, $column, $row) {
                      return view('backend.paiement-failed.payment-type', compact('row'));
                  }),
               Column::make('Expéditeur', 'sender')
                ->format(function ($value, $column, $row) {
                        //dd($row->phone);
                        return view('backend.user.phone-splitter',compact('row'));
                }),

               Column::make('Destinataire', 'receiver')
                ->format(function ($value, $column, $row) {
                    //dd($row->phone);
                    return view('backend.user.phone-splitter',compact('row'));
                }),
               Column::make('Montant (XOF)')
                   ->format(function($value, $column, $row) {
                       return format_amount($row->amount); 
                   }),
               Column::make('Effectué par:')
                   ->format(function($value, $column, $row) {
                       return $row->user ? "{$row->user->lastname} {$row->user->firstname}" : "";
                   }),
               
               Column::make('Actions', 'id')
                   ->format(function($value, $column, $row) {
                       $nameOne = "Raison";
                       return view('backend.paiement-failed.actions', compact('nameOne', 'row'));
                   })
           ];
        }else {
            return [
                Column::make('Date')
                   ->format(function($value, $column, $row) {
                       return date_format_fr($row->created_at); 
                   }),
               Column::make('Reference', 'reference'),
               Column::make('Mode de paiement', 'type')
                  ->format(function($value, $column, $row) {
                      return view('backend.paiement-failed.payment-type', compact('row'));
                  }),
               
               Column::make('Expéditeur', 'sender')
                ->format(function ($value, $column, $row) {
                    //dd($row->phone);
                    return view('backend.user.phone-splitter',compact('row'));
                }),
             
               Column::make('Destinataire', 'receiver')
                ->format(function ($value, $column, $row) {
                    //dd($row->phone);
                    return view('backend.user.phone-splitter',compact('row'));
                }),
               Column::make('Montant (XOF)')
                   ->format(function($value, $column, $row) {
                       return format_amount($row->amount); 
                   }),
               Column::make('Effectué par:')
                   ->format(function($value, $column, $row) {
                       return $row->user ? "{$row->user->lastname} {$row->user->firstname}" : "";
                   }),
               
              
           ];
        }
       
    }

    public function query(): Builder
    {
        return PaiementFailed::query()
        			->fromAgribusinessAndBuyer()
        			->where('status','IMPAYE')
        			->orderByDesc('created_at');
    }
}
