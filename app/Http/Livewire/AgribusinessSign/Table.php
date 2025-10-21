<?php

namespace App\Http\Livewire\AgribusinessSign;

use App\Models\User;
use App\Models\Stock;
use Livewire\Component;
use App\Models\Permission;
use App\Models\Agribusiness;
use App\Models\AgribusinessSign;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;
use Rappasoft\LaravelLivewireTables\DataTableComponent;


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
        $this->emit('openModal', 'agribusiness-sign.agribusiness-sign-excel', [
            'queryAgribusinessSign' => [
                'selectedKeys' => $this->selectedKeys(),
                'userId' => auth()->id()
            ]
        ]);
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

    public function getDataForExcel()
    {
        $data = [];
        foreach ($this->query()->get() as $row) {
            $checkAgribusiness = Agribusiness::where('reference', $row->matricule)
                ->first();
            $status = '';
            if (isset($checkAgribusiness)) {
                $status = 'Compte validé';
            } else {
                $status = 'Compte en Attente';
            }
            $data[] = [
                'Matricule' => $row->matricule,
                'Nom Commerciale' => $row->name,
                'Manager' => $row->managerfistname . ' ' . $row->managerlastname,
                'Contact' => $row->phone,
                'Status' => $status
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
            Column::make('Matricule', 'matricule')
                ->sortable(),
            Column::make('Sigle', 'sigle')
                ->sortable(),

            Column::make('Nom Commerciale', 'name')
                ->format(function ($value, $column, $row) {
                    return view('backend.agribusiness-sign.title', compact('row'));
                    //return $row->name;
                }),
            Column::make('Contact cooperative', 'phone')
                ->format(function ($value, $column, $row) {
                    return view('backend.user.phone-splitter', compact('row'));
                }),
            Column::make('Manager', 'manager')
                ->format(function ($value, $column, $row) {
                    //dump($row);
                    return $row->managerfistname . ' ' . $row->managerlastname;
                }),

            Column::make('Date de création', 'created_at')
                ->format(function ($value, $column, $row) {
                    $date = date('d-m-Y', strtotime($row->created_at));
                    return $date;
                }),



            Column::make('Status')
                ->format(function ($value, $column, $row) {
                    $checkAgribusiness = Agribusiness::where('reference', $row->matricule)
                        ->first();
                    if (isset($checkAgribusiness)) {
                        $status = 'Compte validé';
                    } else {
                        $status = 'Validation PUSH en attente';
                    }
                    return $status;
                })
                ->sortable(),

        ];
    }

    public function query(): Builder
    {
        return AgribusinessSign::query()
            ->orderByDesc('created_at')
            ->whereNotIn('matricule', function ($query) {
                $query->select('reference')
                    ->from('agribusinesses');
            })
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('name', 'like', '%' . $search . '%');
                $query->orWhere('matricule', 'like', '%' . $search . '%');
                $query->orWhere('sigle', 'like', '%' . $search . '%');
                $query->orWhere('address', 'like', '%' . $search . '%');
            })->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            });
    }
}
