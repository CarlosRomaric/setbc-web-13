<?php

namespace App\Http\Livewire\RechargeRequest;

use App\Models\RechargeRequest;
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

class RechargeRequestTable extends DataTableComponent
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

    protected string $tableName = 'recharge_requests';

    public function exportSelected()
    {
        return Excel::download(new ExportExcel($this->query()->get()), 'document-'.date('d-m-Y-H-m').'.xlsx');
    }
    
    public function mount()
    {
        $this->recharge_request = new RechargeRequest();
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
            Column::make('Delegue/Pisteur', 'lastname')
                ->format(function ($value, $column, $row) {
                
                    $name = $row->user->firstname.' '.$row->user->lastname;
                	$data = $name.'<br>'.$row->user->phone;
                    return view('backend.actions.html', compact('data'));
                })
                ->sortable(),
            Column::make('Message', 'amount')
                ->format(function ($value, $column, $row) {
                   //dd(format_amount($row->amount));
                    return 'Demande de rechargement de: '.format_amount($row->amount).' FCFA';
                }),
            Column::make('Montant rechargé', 'recharge_amount')
                ->format(function ($value, $column, $row) {

                    return format_amount($row->amount).' FCFA';
                    //return format_amount($row->recharge_amount).' FCFA';
                }),
            Column::make('Statut', 'status')
                ->format(function ($value, $column, $row) {
                    
                    
                        return view('backend.recharge-request.status', compact('row'));
                   
                	
                }),
            Column::make('Date de demande','created_at')
                ->format(function ($value, $column, $row) {

                    return date('d-m-Y H:i:s', strtotime($row->created_at));
                })
                ->sortable(),
             Column::make('Actions', 'id')
                 ->format(function($value, $column, $row) {

                    $nameOne = '';
                    $linkOne = '';
                    $nameTwo = '';
                    $linkTwo = '';
                    $nameThree = '';
                    $linkThree = '';
                    $nameFour = '';
                    $linkFour = '';

                    $nameFour = "Traiter la demande <i class='fa fa-check' ></i>";
                    
                    $linkFour = route('backend.delegues.index', ['recharge_request' => $row]);
                    
                    $nameOne = 'Détails';
                    $linkOne = route('backend.recharge-requests.show', ['recharge_request' => $value]);
                    
                 	$user= $row->user;
                    
                    
                    return view('backend.lot.actions', compact('nameOne', 'linkOne','nameTwo', 'linkTwo','nameFour', 'linkFour', 'row','user'));
                 })
        ];
    }

    public function query(): Builder
    {
        $customQuery = RechargeRequest::query()
 		    ->orderByDesc('created_at')
            ->with('user')
            ->where('status','=','0');
    	
    	if (!auth()->user()->isAdmin() && !auth()->user()->isDeveloper() && !auth()->user()->isPanelysAgent()) {
        	$customQuery = $customQuery->whereHas('user', function ($query) {
               $query->where(!is_null(auth()->user()->agribusiness_id) ? 'agribusiness_id' : 'buyer_id', '=', !is_null(auth()->user()->agribusiness_id) ? auth()->user()->agribusiness_id : auth()->user()->buyer_id);
            });
        }
           
        return $customQuery->when($this->getFilter('search'), function ($query, $search) {
            $query->where('amount', 'like', '%'.$search.'%');
            $query->orWhere('created_at', 'like', '%'.$search.'%');
            $query->orWhereHas('user', function($query) use ($search) {
                $query->where('firstname', 'like', '%'.$search.'%');
                $query->orWhere('lastname', 'like', '%'.$search.'%');
                $query->orWhere('phone', 'like', '%'.$search.'%');
                $query->orWhere('username', 'like', '%'.$search.'%');
                $query->orWhere('email', 'like', '%'.$search.'%');
            })
            ->orderByDesc('created_at');    
         });    
    }
}
