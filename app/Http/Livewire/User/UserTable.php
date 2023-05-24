<?php

namespace App\Http\Livewire\User;

use App\Models\Permission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class UserTable extends DataTableComponent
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
        'destroySelected' => 'Suppression',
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
            Column::make('Nom et prénoms', 'lastname')
                ->format(function ($value, $column, $row) {
                    return view('backend.user.fullname', compact('row'));
                })
                ->sortable(),
            Column::make('Email', 'email'),
            Column::make('Rôles', 'roles')
                ->format(function ($value, $column, $row) {
                    return view('backend.user.role-items', compact('value'));
                }),
            Column::make('Crée le', 'created_at')
                ->format(function ($value, $column, $row) {
                    return date_format_fr($value);
                })
                ->sortable(),
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    if (Gate::check('USER EDITION') || Gate::check('USER ASSIGN ROLE')) {

                        $nameOne = "";
                        $linkOne = "";
                        $nameTwo = "";
                        $linkTwo = "";
                        $nameThree = "";
                        $linkThree = "";

                        if (Gate::check('USER EDITION')) {
                            $nameOne = "Modifier";
                        }

                        if (Gate::check('USER ASSIGN ROLE')) {
                            $nameTwo = "Rôles";
                        	$nameTwo = '';
                            $linkTwo = route('backend.users.role.create', ['user' => $value]);
                        }

                        return view('backend.user.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'row'));
                    }
                    return null;
                })
        ];
    }

    public function query(): Builder
    {
        if(auth()->user()->type=="COOPERATIVE"){
            return User::query()
        	->retrievingByType()
            ->orderByDesc('created_at')
            ->where('type','=','COOPERATIVE')
            ->orWhere('type','=','COOPERATIVE-SUPERVISEUR')
            ->where('username_panelys','=',auth()->user()->username_panelys)
            //->orderBy('firstname')
            ->when($this->getFilter('search'), function ($query, $search) {
            	$query->retrievingByType();
                $query->where('lastname', 'like', '%'.$search.'%');
                $query->orWhere('firstname', 'like', '%'.$search.'%');
                $query->orWhere('email', 'like', '%'.$search.'%');
            	$query->orWhere('phone', 'like', '%'.$search.'%');
            	$query->orWhere('username', 'like', '%'.$search.'%');
                $query->orWhereHas('roles',function ($q) use ($search) {
                    $q->where('name', 'like', '%'.$search.'%');
                });
            });
        }
        //dd(auth()->user()->role_user->id);
        if(auth()->user()->type=="COOPERATIVE-SUPERVISEUR"){
            //dd(auth()->user()->agribusiness_id);
            return User::query()
        	->retrievingByType()
            ->orderByDesc('created_at')
            ->where('username_panelys','=',auth()->user()->username_panelys)
            //->orderBy('firstname')
            ->when($this->getFilter('search'), function ($query, $search) {
            	$query->retrievingByType();
                $query->where('lastname', 'like', '%'.$search.'%');
                $query->orWhere('firstname', 'like', '%'.$search.'%');
                $query->orWhere('email', 'like', '%'.$search.'%');
            	$query->orWhere('phone', 'like', '%'.$search.'%');
            	$query->orWhere('username', 'like', '%'.$search.'%');
                $query->orWhereHas('roles',function ($q) use ($search) {
                    $q->where('name', 'like', '%'.$search.'%');
                });
            });
        }
        
            return User::query()
        	->retrievingByType()
            ->orderByDesc('created_at')
            //->orderBy('lastname')
            //->orderBy('firstname')
            ->when($this->getFilter('search'), function ($query, $search) {
            	$query->retrievingByType();
                $query->where('lastname', 'like', '%'.$search.'%');
                $query->orWhere('firstname', 'like', '%'.$search.'%');
                $query->orWhere('email', 'like', '%'.$search.'%');
            	$query->orWhere('phone', 'like', '%'.$search.'%');
            	$query->orWhere('username', 'like', '%'.$search.'%');
                $query->orWhereHas('roles',function ($q) use ($search) {
                    $q->where('name', 'like', '%'.$search.'%');
                });
            });
       

        
    }
}
