<?php

namespace App\Http\Livewire\Culture;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\Culture;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class CultureTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'name' => 'Nom de la spéculation',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'cultures';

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
        return [
            Column::make('Nom de la spéculation', 'name')
                ->sortable(),
            Column::make('TOTAL ACHETÉ')
                ->format(function ($value, $column, $row) {

                    return $this->total_purchase_weight();
                }),
            Column::make('EN COURS DE RECEPTION')
                ->format(function ($value, $column, $row) {

                    return $this->total_purchase_weight_in_progress();
                }),
            Column::make('RÉCEPTIONNÉ')
                ->format(function ($value, $column, $row) {

                    return $this->total_purchase_weight_receiving();
                }),
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "";
                    $linkTwo = "";
                    $nameThree = "";
                    $linkThree = "";
                    if (Gate::check('SPECULATION EDITION')) {
                        $nameOne = "Modifier";
                        return view('backend.culture.actions', compact('nameOne', 'row'));
                    }
                    return null;
                })
        ];
    }
    public function total_purchase(){

        if(auth()->user()->type=='CONSEIL'){
            return Purchase::all()->count();
        }else{
            return DB::select("SELECT COUNT(purchases.id) as total_purchase FROM purchases,users WHERE users.id=purchases.user_id 
                                AND users.agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_purchase+0;
        }
    }

    private function total_purchase_weight()
    {
        if(auth()->user()->type=='CONSEIL'){
            return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases WHERE purchase_items.purchase_id=purchases.id ")[0]->total_weight+0;
        }else{
            return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users WHERE purchase_items.purchase_id=purchases.id 
                            AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_weight+0;
        }
    }
    
    private function total_purchase_weight_receiving()
    {
                            
        if(auth()->user()->type=='CONSEIL'){
            return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,verified_purchase_items WHERE purchase_items.purchase_id=purchases.id 
                                AND verified_purchase_items.purchase_item_id=purchase_items.id
                                AND verified_purchase_items.status='CORRECT' ")[0]->total_weight+0;
        }else{
            return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,verified_purchase_items,users WHERE purchase_items.purchase_id=purchases.id 
                                AND verified_purchase_items.purchase_item_id=purchase_items.id
                                AND verified_purchase_items.status='CORRECT' 
                                AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_weight+0;
        }
    }

    private function total_purchase_weight_in_progress()
    {
        return $this->total_purchase_weight()-$this->total_purchase_weight_receiving();;
    }
    

    public function query(): Builder
    {
        return Culture::query()->orderBy('name');
    }
}
