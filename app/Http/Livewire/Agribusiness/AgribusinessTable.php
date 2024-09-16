<?php

namespace App\Http\Livewire\Agribusiness;

use App\Models\User;
use App\Models\Stock;
use App\Models\Permission;
use App\Models\Agribusiness;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class AgribusinessTable extends DataTableComponent
{
    use LivewireAlert;

    public $delegation_id;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'name' => 'Nom',
        'sigle' => 'Sigle',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $pageName = 'agribusinesses';

    public function exportSelected()
    {
        $data = $this->getDataForExcel();
        return Excel::download(new ExportExcel($data), 'document-liste-des-cooperatives-'.date('d-m-Y-H-m').'.xlsx');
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

    public function getDataForExcel(){
        $data = [];
        foreach ($this->query()->get() as  $row) {
            if (isset($row->sender)) {
                $numeroTelephone =  $row->sender; // Numéro de téléphone sans formatage
                
                // Extraire les 3 premiers chiffres
                $firstThreeDigits = substr($numeroTelephone, 0, 3);
    
                // Extraire les chiffres restants
                $remainingDigits = substr($numeroTelephone, 3);
    
                // Diviser la chaîne de caractères en groupes de trois chiffres
                $groupes = str_split($remainingDigits, 2);
                // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = $firstThreeDigits . ' ' . implode(' ', $groupes);
           }else {
                $numeroTelephone =  $row->phone;
                // Diviser la chaîne de caractères en groupes de deux chiffres
                $groupes = str_split($numeroTelephone, 2);
               
                 // Joindre les groupes avec des espaces
                $numeroTelephoneFormate = implode(' ', $groupes);
           }
          $data[] = [
            'Identifiant'=>$row->reference,
            'Raison sociale (DR-DD)'=>$row->sigle.'  '.$row->delegation->delegation_name.' - '.$row->departement,
            'Contact'=>$numeroTelephoneFormate,
            'Qté en stock (Kg)'=>''.format_amount(Stock::agribusinessVerifiedStockQuery($row->id)).'',
            'Qté achetée (Kg)'=>''.format_amount(Agribusiness::agribusinessBuyQuery($row->id)).' ',
           ];
        }
        return $data;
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
            DB::table($this->pageName)
                ->whereIn('id', $this->selectedKeys())
                ->delete();
        }

        $this->resetAll();
    }

    public function columns(): array
    {
        return [
            Column::make('Identifiant', 'reference')
                ->format(function ($value, $column, $row) {
                    
                    // return Agribusiness::agribusinessBuyQuery($value);
                	$data = "<b>$value</b>";
                	return view('backend.actions.html', compact('data'));
                })
                ->sortable(),
            Column::make('Raison sociale (DR-DD)')
                ->format(function ($value, $column, $row) {
                	$data = '<div class="flex flex-row text-cent">
                        <div class="flex flex-col px">
                            <div class="text-md font-bolder"><b>'.$row->sigle.'</b></div>
                            <div class="text-md font-bolder" style="font-size:12px"><b>'.$row->delegation->delegation_name.' - '.$row->departement.'</b></div>
                        </div>
                    </div>';
                	return view('backend.actions.html', compact('data'));
                })
                ->sortable(),
                Column::make('Nom Commerciale','name')
                ->format(function($value, $column, $row){
                    return view('backend.agribusiness.name', compact('row'));
                    //return $row->name;
                }),
                Column::make('Contact', 'phone')
                ->format(function($value, $column, $row){
                    return view('backend.user.phone-splitter', compact('row'));
                }),
            Column::make('Qté en stock (Kg)', 'id')
                ->format(function ($value, $column, $row) {
                	$data = "<b>".format_amount(Stock::agribusinessVerifiedStockQuery($value))."</b>";
                	return view('backend.actions.html', compact('data'));
                }),
            Column::make('Qté achetée (Kg)', 'id')
                ->format(function ($value, $column, $row) {
                	$data = "<b>".format_amount(Agribusiness::agribusinessBuyQuery($value))."</b>";
                	return view('backend.actions.html', compact('data'));
                }),
            Column::make('Action(s)', 'id')
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "";
                    $linkTwo = "";
                    $nameThree = "";
                    $linkThree = "";
                         
                    if(auth()->user()->type=='CONSEIL' || auth()->user()->type=='DELEGATION'){
                        
                        $nameTwo = "Consulter le tableau de bord";
                        $linkTwo =  "/cooperatives/$value/show";
	                    // $nameThree = $row->status==0 ? 'Activer <i class="fa fa-unlock" aria-hidden="true"></i>' : 'Désactiver <i class="fa fa-lock" aria-hidden="true"></i>';
                     	// $linkThree = route('backend.agribusinesses.status', ['agribusiness' => $value]);
	                    // $linkThree =  '#';
                    	
                    }
                    if (Gate::check('COOPERATIVE EDITION')) {
                        $nameOne = "Modifier";
                        return view('backend.agribusiness.actions', compact(['nameOne','nameTwo','linkTwo','nameThree','linkThree'], 'row'));
                    }else{
                        return view('backend.agribusiness.actions', compact(['nameTwo','linkTwo','nameThree','linkThree'], 'row'));
                    }                           
                })
        ];
    }

    public function query(): Builder
    {
        $this->delegation_id = session()->get('delegation_id');
    
        $isAdminOrSpecialRole = auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent();
        $isDelegationIdEmpty = is_null($this->delegation_id) || $this->delegation_id == "";
    
        $query = Agribusiness::query()->limit(10)
            ->orderByDesc('created_at')
            ->with(['delegation', 'users']);
    
        if ($isAdminOrSpecialRole && $isDelegationIdEmpty) {
            $query->when($this->getFilter('search'), function ($query, $search) {
                $query->where(function($query) use ($search) {
                    $query->where('reference', 'like', $search.'%')
                        ->orWhere('phone', 'like', str_replace(' ','',$search).'%')
                        ->orWhere('name', 'like', $search.'%')
                        ->orWhere('sigle', 'like', $search.'%')
                        ->orWhere('city', 'like', $search.'%')
                        ->orWhere('departement', 'like', $search.'%')
                        ->orWhere('address', 'like', $search.'%')
                        ->orWhere('sms_amount', 'like', $search.'%')
                        ->orWhereHas('delegation', function ($q) use ($search) {
                            $q->where('delegation_name', 'like', $search.'%');
                        });
                });
            })->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
        } else {

            if(is_null($this->delegation_id))
            {
                $this->delegation_id = auth()->user()->delegation->id;
            }

            $query->where('delegation_id', '=', $this->delegation_id)
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where(function($query) use ($search) {
                        $query->where('reference', 'like', $search.'%')
                            ->orWhere('phone', 'like', str_replace(' ','',$search).'%')
                            ->orWhere('name', 'like', $search.'%')
                            ->orWhere('sigle', 'like', $search.'%')
                            ->orWhere('city', 'like', $search.'%')
                            ->orWhere('departement', 'like', $search.'%')
                            ->orWhere('address', 'like', $search.'%')
                            ->orWhere('sms_amount', 'like', $search.'%')
                            ->orWhereHas('delegation', function ($q) use ($search) {
                                $q->where('delegation_name', 'like', $search.'%');
                            });
                    });
                })->when($this->getFilter('start_date'), function ($query, $startDate) {
                    $query->whereDate('created_at', '>=', $startDate);
                })->when($this->getFilter('end_date'), function ($query, $endDate) {
                    $query->whereDate('created_at', '<=', $endDate);
                });
        }
    
        return $query;
    }
}
