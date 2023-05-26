<?php

namespace App\Http\Livewire\Magasinier;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class MagasinierTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'lastname' => 'Nom',
        'firstname' => 'Prénoms',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'users';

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
            Column::make('Matricule', 'reference')
                ->sortable(),
            Column::make('Nom et prénoms', 'lastname')
                ->format(function ($value, $column, $row) {
                    return view('backend.user.fullname', compact('row'));
                })
                ->sortable(),
            Column::make('Nom d\'utilisateur', 'username')
                ->sortable(),
            Column::make('Contact', 'phone')
                ->format(function ($value, $column, $row) {
                    //dd($row->phone);
                    return view('backend.user.phone-splitter',compact('row'));
                }),
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "Magasins";
                    $linkTwo = route('backend.magasiniers.storage.create', ['user' => $row->id]);
                    $nameThree = "";
                    $linkThree = "";
                    if (Gate::check('MAGASINIER EDITION')) {
                        $nameOne = "Modifier";
                        return view('backend.magasinier.actions', compact('nameOne', 'row', 'nameTwo', 'linkTwo'));
                    }
                    return null;
                })
        ];
    }

    public function query(): Builder
    {
    	
    	if(auth()->user()->type=="DELEGATION"){
        
    		return User::query()
                ->orderByDesc('created_at')
	            ->where('type', '=', 'MAGASINIER')
            	->with('agribusiness')
           		->whereHas('agribusiness', function ($query) {
                	$query->where('delegation_id', '=', auth()->user()->delegation_id);
            	})
            	->when($this->getFilter('search'), function ($query, $search) {
                	$query->where('reference', 'like', '%'.$search.'%');
                	$query->orWhere('lastname', 'like', '%'.$search.'%');
                	$query->orWhere('firstname', 'like', '%'.$search.'%');
                	$query->orWhere('email', 'like', '%'.$search.'%');
                	$query->orWhere('phone', 'like', '%'.$search.'%');
                	$query->orWhere('username', 'like', '%'.$search.'%');
            	});
        
        }
    
        return User::query()
            ->retrievingByType()
            ->orderByDesc('created_at')
            //->orderBy('lastname')
            //->orderBy('firstname')
            ->orderByDesc('created_at')
            ->where('type', '=', 'MAGASINIER')
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('reference', 'like', '%'.$search.'%');
                $query->orWhere('lastname', 'like', '%'.$search.'%');
                $query->orWhere('firstname', 'like', '%'.$search.'%');
                $query->orWhere('email', 'like', '%'.$search.'%');
                $query->orWhere('phone', 'like', '%'.$search.'%');
                $query->orWhere('username', 'like', '%'.$search.'%');
            });
    }
}
