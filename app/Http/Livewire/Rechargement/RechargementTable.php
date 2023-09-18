<?php

namespace App\Http\Livewire\Rechargement;

use App\Models\Rechargement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class RechargementTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'name' => 'Année',
        'price' => 'Prix bord champ (FCFA)',
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        //'destroySelected' => 'Suppression',
    ];

    protected string $tableName = 'rechargements';

    public function exportSelected()
    {
        $data = $this->getDataForExcel();
        return Excel::download(new ExportExcel($data), 'document-historique-rechargement'.date('d-m-Y-H-m').'.xlsx');
    }

    public function getDataForExcel(){
        $data = [];
        foreach ($this->query()->get() as $row) {
          $data[]= [
            'Intitulé'=>$row->title,
            'Utilisateur'=>$row->user->lastname.' '.$row->user->firstname,
            'Montant (FCFA)'=>$row->amount,
            'Date de la Demande'=>date('d-m-Y H:i:s',strtotime($row->created_at)),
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
            Column::make('Intitulé','title')
            ->format(function($value, $column, $row){
                return view('backend.rechargement.title', compact('row'));
            })->addClass('w-64'),
            Column::make('Utilisateur','autor')
                ->format(function($value, $column, $row) {
                    //dump($row);
                    return $row->user->lastname.' '.$row->user->firstname;
                }),
            Column::make('Montant','amount')
                ->format(function($value, $column, $row) {
                    return format_amount($value).' FCFA';
                })
                ->sortable(),
            Column::make('Date de la demande','created_at')
                ->format(function($value, $column, $row) {
                    return date('d-m-Y H:i:s',strtotime($value));
                })
                ->sortable(),
            Column::make('Pièce jointe')
                ->format(function($value, $column, $row) {
                	return view('backend.rechargement.actions', compact('row'));
                }),
        ];
    }

    public function query(): Builder
    {
        return Rechargement::query()
            ->orderBy('created_at','DESC')
        	->where('user_id','=',auth()->user()->id)
            ->with('user')
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('autor', 'like', '%'.$search.'%');
                $query->orWhere('title', 'like', '%'.$search.'%');
                $query->orWhere('amount', 'like', '%'.$search.'%');
                $query->orWhereDate('created_at', '=', date('Y-m-d', strtotime($search)));
            });
    }
}
