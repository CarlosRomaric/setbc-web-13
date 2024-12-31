<?php

namespace App\Http\Livewire\User;

use App\Models\User;
use App\Models\Permission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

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
        //'destroySelected' => 'Suppression',
    ];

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

    protected string $tableName = 'users';

    public function exportSelected()
    {
        $userId = auth()->user()->id;
        $this->emit('openModal', 'user.user-excel',['userId'=>$userId]);
    }

    public function getDataForExcel(){
        $data = [];
        foreach ($this->query()->get() as $row) {
            
            $numeroTelephone =  $row->phone; // Numéro de téléphone sans formatage

            // Diviser la chaîne de caractères en groupes de deux chiffres
            $groupes = str_split($numeroTelephone, 2);
        
            // Joindre les groupes avec des espaces
            $numeroTelephoneFormate = implode(' ', $groupes);
            $name="";
            if($row->type == "ACHETEUR" || $row->type == "COOPERATIVE" || $row->type=="COOPERATIVE-SUPERVISEUR" || $row->type == "DELEGUE"   || $row->type == "PISTEUR"){
                if($row->type == "ACHETEUR"){
                    $name= $numeroTelephoneFormate.' '. $row->buyer ? ($row->buyer->name ?: "{$row->buyer->lastname} {$row->buyer->firstname}") : "";               
                }
                if($row->type == "COOPERATIVE" || $row->type=="COOPERATIVE-SUPERVISEUR"){
                    $name = $numeroTelephoneFormate;
                }
                if($row->type == "PISTEUR"){
                    $name = $row->buyer->type.': '.$row->buyer->name ?? $row->buyer->firstname.' '.$row->buyer->lastname;
                }
            }
            $role  = [];
            foreach ($row->roles as $value) {
               $role = $value->name .' ';
            }

           $data[]=[
               'Nom & Prénoms'=> $name,
               'Email'=>$row->email,
               'Role'=>$role,
               'Crée le '=>date('d-m-Y',strtotime($row->created_at)),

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
                    return date('d-m-Y H:i:s', strtotime($value));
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
                $query->where(function ($subquery) use ($search) {
                    $subquery->where('lastname', 'like', '%'.$search.'%');
                    $subquery->orWhere('firstname', 'like', '%'.$search.'%');
                    $subquery->orWhere('email', 'like', '%'.$search.'%');
                    $subquery->orWhere('phone', 'like', '%'.$search.'%');
                    $subquery->orWhere('username', 'like', '%'.$search.'%');
                    $subquery->orWhereHas('roles',function ($q) use ($search) {
                        $q->where('name', 'like', '%'.$search.'%');
                    });
                });
               
            })->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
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
            })->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
        }
        
        if(auth()->user()->type=="DELEGATION"){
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
            })->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            })
            ->where('delegation_id','=',auth()->user()->delegation_id);
        }
        if(auth()->user()->type=="ADG"){
            return User::query()        
            ->retrievingByType()            
            ->orderByDesc('created_at')
            ->where('username_panelys','=',auth()->user()->username_panelys)            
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
            })->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
        }
           
        

        // return User::query()
        // 	->retrievingByType()
        //     ->orderByDesc('created_at')
        //     //->orderBy('lastname')
        //     //->orderBy('firstname')
        //     ->when($this->getFilter('search'), function ($query, $search) {
        //     	$query->retrievingByType();
        //         $query->where('lastname', 'like', '%'.$search.'%');
        //         $query->orWhere('firstname', 'like', '%'.$search.'%');
        //         $query->orWhere('email', 'like', '%'.$search.'%');
        //     	$query->orWhere('phone', 'like', '%'.$search.'%');
        //     	$query->orWhere('username', 'like', '%'.$search.'%');
        //         $query->orWhereHas('roles',function ($q) use ($search) {
        //             $q->where('name', 'like', '%'.$search.'%');
        //         });
        //     })->when($this->getFilter('start_date'), function ($query, $startDate) {
        //         $query->whereDate('created_at', '>=', $startDate);
        //     })
        //     ->when($this->getFilter('end_date'), function ($query, $endDate) {
        //         $query->whereDate('created_at', '<=', $endDate);
        // });
       

        
    }
}
