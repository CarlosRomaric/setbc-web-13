<?php

namespace App\Http\Livewire\RechargeRequest;

use App\Models\Year;
use App\Models\Agribusiness;
use App\Models\RechargeRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class RechargeRequestTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];
    public $alert;
    public $recharge_request;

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
        $queryRechargeRequest = [
            'ids' => $this->selectedKeys(),
            'search' => $this->getFilter('search'),
            'start_date' => $this->getFilter('start_date'),
            'end_date' => $this->getFilter('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
        ];
        
        $this->emit('openModal', 'recharge-request.recharge-request-excel',['queryRechargeRequest'=>$queryRechargeRequest]);
    }

    public function mount()
    {
        $this->recharge_request = new RechargeRequest();
    }

    public function filters(): array
    {
        return [
            'start_date' => Filter::make('Date de début')
                ->date([]),
            'end_date' => Filter::make('Date de fin')
                ->date([])
        ];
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
                    //dump($row);
                    $name = $row->user->firstname . ' ' . $row->user->lastname;
                    $data = $name . '<br>' . $row->user->phone;
                    return view('backend.actions.html', compact('data'));
                })
                ->sortable(),
            // Column::make('Message', 'amount')
            //     ->format(function ($value, $column, $row) {

            //         return 'Demande de rechargement de: '.format_amount($row->amount).' FCFA';
            //     }),
            Column::make('Montant', 'recharge_amount')
                ->format(function ($value, $column, $row) {

                    return format_amount($row->amount) . ' FCFA';
                    //return format_amount($row->recharge_amount).' FCFA';
                }),
            // Column::make('Statut', 'status')
            //     ->format(function ($value, $column, $row) {

            //         return view('backend.recharge-request.status', compact('row'));
            //     }),
            Column::make('Date de demande', 'created_at')
                ->format(function ($value, $column, $row) {
                    return view('backend.recharge-request.date', compact('row'));
                })
                ->sortable(),

            Column::make('TRAITER LA DEMANDE', 'id')
                ->format(function ($value, $column, $row) {

                    $nameOne = '';
                    $linkOne = '';
                    $nameTwo = '';
                    $linkTwo = '';
                    $nameThree = '';
                    $linkThree = '';
                    $nameFour = '';
                    $linkFour = '';

                    $nameFour = "Traiter la demande";

                    $linkFour = route('backend.delegues.index', ['recharge_request' => $row]);

                    $nameOne = 'Détails';
                    $linkOne = route('backend.recharge-requests.show', ['recharge_request' => $value]);

                    $user = $row->user;


                    return view('backend.lot.actions', compact('nameOne', 'linkOne', 'nameTwo', 'linkTwo', 'nameFour', 'linkFour', 'row', 'user'));
                })
        ];
    }

    public function query(): Builder
    {
        $customQuery = RechargeRequest::query()
            ->orderByDesc('created_at')
            ->with('user')
            ->where('status', '=', '0');

        $customQuery->when($this->getFilter('search'), function ($query, $search) {
            $query->where('amount', 'like', $search);
            $query->orWhere('created_at', 'like', '%' . $search . '%');
            $query->orWhereHas('user', function ($query) use ($search) {
                $query->where('firstname', 'like', '%' . $search . '%');
                $query->orWhere('lastname', 'like', '%' . $search . '%');
                $query->orWhere('phone', 'like', '%' . $search . '%');
                $query->orWhere('username', 'like', '%' . $search . '%');
            });
        })->when($this->getFilter('start_date'), function ($query, $startDate) {
            $query->whereDate('created_at', '>=', $startDate);
        })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });

        if (!auth()->user()->isAdmin() && !auth()->user()->isDeveloper() && !auth()->user()->isPanelysAgent()) {
            $customQuery = $customQuery->whereHas('user', function ($query) {
                $query->where(!is_null(auth()->user()->agribusiness_id) ? 'agribusiness_id' : 'buyer_id', '=', !is_null(auth()->user()->agribusiness_id) ? auth()->user()->agribusiness_id : auth()->user()->buyer_id);
            });
        }

        return $customQuery;
    }
}
