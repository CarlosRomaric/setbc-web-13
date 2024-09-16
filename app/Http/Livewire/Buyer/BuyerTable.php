<?php

namespace App\Http\Livewire\Buyer;

use App\Models\Buyer;
use App\Models\Stock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

class BuyerTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];
	
	

    public array $sortNames = [
        'lastname' => 'Nom',
        'firstname' => 'Prénoms',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

   
    protected string $tableName = 'buyers';

    public function exportSelected()
    {
        $data = $this->getDataForExcel();
        return Excel::download(new ExportExcel($data), 'document-'.date('d-m-Y-H-m').'.xlsx');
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
        
        foreach($this->query()->get() as $row){
            $numeroTelephone =  $row->phone;
            // Diviser la chaîne de caractères en groupes de deux chiffres
            $groupes = str_split($numeroTelephone, 2);
           
             // Joindre les groupes avec des espaces
            $numeroTelephoneFormate = implode(' ', $groupes);
            $data[]=[
                'Type/RC'=>$row->type.'/'.$row->commercial_register,
                'raison sociale'=>$row->type=='PARTICULIER' ? $row->lastname.' '.$row->firstname : $row->name,
                'Numéro de Téléphone'=>$numeroTelephoneFormate,
                'Qté achetée  (kg)'=>0,
                'Qté en stock (kg)'=>Stock::buyerVerifiedStock($row->id)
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
            DB::table($this->tableName)
                ->whereIn('id', $this->selectedKeys())
                ->delete();
        }

        $this->resetAll();
    }

    public function columns(): array
    {
        return [
            Column::make('Type/RC')
                ->format(function ($value, $column, $row) {
                	$data = '<div class="flex flex-row text-cent">
                        <div class="flex flex-col px">
                            <div class="text-md font-bolder"> <b>'.$row->type.'</b></div>
                            <div class="text-md font-bolder"> <b>'.$row->commercial_register.'</b></div>
                        </div>
                    </div>';
                	return view('backend.actions.html', compact('data'));
                }),
            Column::make('Raison sociale/Nom')
                ->format(function ($value, $column, $row) {
                    return $row->type=='PARTICULIER' ? $row->lastname.' '.$row->firstname : $row->name;
                })
                ->sortable(),
           
            Column::make('Numéro de téléphone', 'phone')
            ->format(function($value, $column, $row){
                return view('backend.user.phone-splitter', compact('row'));
            }),
            Column::make('Qté achetée  (kg)', 'id')
                ->format(function ($value, $column, $row) {
                    return 0;
                }),
            Column::make('Qté en stock (kg)', 'id')
                ->format(function ($value, $column, $row) {
                    return Stock::buyerVerifiedStock($value);
                }),
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "";
                    $linkTwo = "";
                    $nameThree = "";
                    $linkThree = "";
                
                	if(auth()->user()->type="CONSEIL"){
                    	
	                    $nameThree = $row->status==0 ? 'Activer <i class="fa fa-unlock" aria-hidden="true"></i>' : 'Désactiver <i class="fa fa-lock" aria-hidden="true"></i>';
                     	$linkThree = route('backend.buyers.status', ['buyer' => $value]);
                    }
                
                    if (Gate::check('ACHETEUR EDITION')) {
                        $nameOne = "Modifier";
                        return view('backend.buyer.actions', compact('nameOne','linkThree','nameThree','row'));
                    }
                    return null;
                })
        ];
    }

    public function query(): Builder
    {
        return Buyer::query()
            //->orderBy('name')
            //->orderBy('lastname')
            //->orderBy('firstname')
            ->orderByDesc('firstname')
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('name', 'like', '%'.$search.'%');
                $query->orWhere('lastname', 'like', '%'.$search.'%');
                $query->orWhere('firstname', 'like', '%'.$search.'%');
                $query->orWhere('phone', 'like', '%'.$search.'%');
                $query->orWhere('address', 'like', '%'.$search.'%');
                $query->orWhere('type', 'like', '%'.$search.'%');
                $query->orWhere('created_year', 'like', '%'.$search.'%');
            })->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
    }
}
