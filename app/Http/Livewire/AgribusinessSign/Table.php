<?php

namespace App\Http\Livewire\AgribusinessSign;

use App\Models\AgribusinessSign;
use App\Models\Agribusiness;
use Livewire\Component;
use App\Models\Permission;
use App\Models\Stock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;


class Table extends DataTableComponent
{
    use LivewireAlert;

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

    protected string $pageName = 'agribusinesses_signs';

    public function exportSelected()
    {
        return Excel::download(new ExportExcel($this->query()->get()), 'document-'.date('d-m-Y-H-m').'.pdf');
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
            Column::make('Matricule', 'matricule')
                ->sortable(),
            
            Column::make('Nom Commerciale','name')
                ->sortable(),
            Column::make('Manager','manager')
                ->format(function ($value, $column, $row) {
                  return $row->managerfistname.' '.$row->managerlastname;
                }),

            Column::make('Contact', 'phone')
            ->format(function($value, $column, $row){
                return view('backend.user.phone-splitter', compact('row'));
            }),
            
            Column::make('Status')
                ->format(function ($value, $column, $row) {
                    $checkAgribusiness = Agribusiness::where('reference', $row->matricule)
                            ->first();
                    return 'En attente';
                })
                ->sortable(),

        ];
    }

    public function query(): Builder
    {
            return AgribusinessSign::query()
                ->orderByDesc('created_at')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where('name', 'like', '%'.$search.'%');
                    $query->orWhere('sigle', 'like', '%'.$search.'%');
                    $query->orWhere('address', 'like', '%'.$search.'%');
                });
       
    }
}
