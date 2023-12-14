<?php

namespace App\Http\Livewire\Certification;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use App\Models\Certification;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class CertificationTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'name' => 'Nom',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'certifications';

    public function exportSelected()
    {
        $data = $this->getDataForExcel();
        return Excel::download(new ExportExcel($data), 'document-'.date('d-m-Y-H-m').'.xlsx');
    }
    
    public function getDataForExcel(){
        $data = [];
        foreach ($this->query()->get() as $row) {
           $data[]=[
            'Nom'=>$row->name,
            'Code'=>$row->code,
            'Spéculation'=>$row->speculation ? $row->speculation->speculation_name : "",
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
            Column::make('Nom', 'name')
                ->sortable(),
            Column::make('Code', 'code'),
            Column::make('Spéculation', 'speculation_id')
                ->format(function ($value, $column, $row) {
                    //dump($row);
                    return $row->speculation ? $row->speculation->speculation_name : "";
                }),
            Column::make('Actions', 'id')
                ->format(function($value, $column, $row) {
                    $nameOne = "";
                    $linkOne = "";
                    $nameTwo = "";
                    $linkTwo = "";
                    $nameThree = "";
                    $linkThree = "";
                    if (Gate::check('CERTIFICATION EDITION')) {
                        $nameOne = "Modifier";
                        return view('backend.certifications.actions', compact('nameOne', 'row'));
                    }
                    return null;
                })
        ];
    }

    public function query(): Builder
    {
        return Certification::query()
                ->orderByDesc('name')
                ->with('speculation')
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->where('name', 'like', '%'.$search.'%');
                    $query->orWhere('code', 'like', '%'.$search.'%');
                    $query->orWhereHas('speculation',function ($q) use ($search) {
                        $q->where('speculation_name', 'like', '%'.$search.'%');
                    });
                });
    }
}
