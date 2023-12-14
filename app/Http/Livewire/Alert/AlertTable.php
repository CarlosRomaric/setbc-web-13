<?php

namespace App\Http\Livewire\Alert;

use App\Models\Alert;
use App\Models\Year;
use App\Models\Agribusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class AlertTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];
    public $alert;

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'alerts';

    public function exportSelected()
    {
        $data = $this->getDataForExcel();
        
        return Excel::download(new ExportExcel($data), 'document-alertes-'.date('d-m-Y-H-m').'.xlsx');
    }
    
    public function getDataForExcel(){
        $data = [];
        foreach ($this->query()->get() as $row) {
            $state = $row->state==0 ? 'En attente'  : 'Validée';
            $state = $row->state==3 ? 'Refusée'  : $state;

            $data[]=[
                'Coopérative/Acheteur'=>$row->order->user->agribusiness->name ?? $row->order->user->buyer->name ?? $row->order->user->buyer->firstname.' '.$row->order->user->buyer->lastname,
                'Message'=>$row->message,
                'statut'=>$state,
                'Date de commande'=>date('d-m-Y H:i:s',strtotime($row->created_at)),
            ];
        }
        return $data;
    }

    public function mount()
    {
        $this->alert = new Alert();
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
            Column::make('Coopérative/Acheteur')
                ->format(function ($value, $column, $row) {
                    //dump($row);
                    return $row->order->user->agribusiness->name ?? $row->order->user->buyer->name ?? $row->order->user->buyer->firstname.' '.$row->order->user->buyer->lastname;
                    
                })
                ->sortable(),
            Column::make('Message', 'message'),
            Column::make('Statut')
                ->format(function ($value, $column, $row) {

                    $state = $row->state==0 ? 'En attente'  : 'Validée';
                    $state = $row->state==3 ? 'Refusée'  : $state;
                
                	return $state;
                }),
            Column::make('Date de commande','created_at')
                ->format(function ($value, $column, $row) {

                    return date('d-m-Y H:i:s',strtotime($row->created_at));

                }),
             Column::make('Actions', 'id')
                 ->format(function($value, $column, $row) {

                     $nameOne = '';
                     $linkOne = '';

                     if($row->state==0):
                 
                        $nameOne = "Traiter la demande <i class='fa fa-check' ></i>";
                     	$linkOne = route('backend.alerts.treaty', ['alert' => $value]);

                     endif;
                 
                    return view('backend.lot.actions', compact('nameOne', 'linkOne', 'row'));
                 })
        ];
    }

    public function query(): Builder
    {
        return Alert::query()
            ->with(['order.user.agribusiness'])
            ->when($this->getFilter('search'), function ($query, $search) {
                 $query->where('message', 'like', '%'.$search.'%');
                 $query->orWhereHas('order.user.agribusiness',function ($q) use ($search) {
                    $q->where('name', 'like', '%'.$search.'%');
                });
            })            
            ->orderByDesc('created_at');

    }
}
