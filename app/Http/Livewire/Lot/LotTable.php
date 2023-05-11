<?php

namespace App\Http\Livewire\Lot;

use App\Models\Lot;
use App\Models\Departement;
use App\Models\Delegation;
use App\Models\Sealed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;

class LotTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = [
        'refreshList' => 'query',
        'destroySelected'
    ];
    public $lot;

    public array $sortNames = [
        'created_at' => 'Crée le',
    ];

    public array $bulkActions = [
        'exportSelected' => 'Exporter en EXCEL',
        'showSealedDeletingConfirmDialog' => 'Suppression',
    ];

    protected string $tableName = 'lots';

    public function exportSelected()
    {
        return Excel::download(new ExportExcel($this->query()->get()), 'document-'.date('d-m-Y-H-m').'.xlsx');
    }

    public function mount()
    {
        $this->lot = new Lot();
    }

    public function showSealedDeletingConfirmDialog()
    {
        if (! auth()->user()->isDeveloper()) {
            $this->alert('warning', 'Vous n\'êtes pas autorisé à effectuer la suppression des scellés.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);
            return;
        }

        $this->alert('warning', 'Suppression scellé', [
            'position' => 'center',
            'timer' => '',
            'toast' => false,
            'timerProgressBar' => false,
            'text' => 'Etes-vous sûr de bien vouloir supprimer les scellés sélectionnés ?',
            'showConfirmButton' => true,
            'showCancelButton' => true,
            'onConfirmed' => 'destroySelected',
            'onDismissed' => '',
            'confirmButtonText' => 'Oui',
            'cancelButtonText' => 'Non',
            'confirmButtonColor' => '#063844',
            'cancelButtonColor' => '#b8b8b8'
        ]);
    }

    public function destroySelected()
    {
        if ($this->selectedKeys() < 1) {
            $this->alert('warning', 'Sélectionnez les lignes à supprimer.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);

        } else {
            foreach ($this->selectedKeys() as $selectedKey) {
                Sealed::query()
                    ->where('statut', '=', 'NO USED')
                    ->where('lot_id', '=', $selectedKey)
                    ->delete();

                $lot = Lot::find($selectedKey);
                if ($lot->sealeds()->count() < 1) {
                    $lot->delete();
                }
            }

            $this->alert('success', 'Les scellés ont bien été supprimés.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);

            $this->resetAll();
        }
    }

    public function columns(): array
    {
        return [
            Column::make('Crée le', 'created_at')
                ->format(function ($value, $column, $row) {
                    return $value->format('d/m/Y H:i:s') ;
                }),
            Column::make('N° Lot', 'num'),
            Column::make('Département')
                ->format(function ($value, $column, $row) {
                	$departement = Departement::where('id','=',$row->departement_id)->first();
                    return $departement->name ?? '';
                }),
            Column::make('Restant / Total')
                ->format(function ($value, $column, $row) {
                    $used = DB::table('sealeds')
                    ->where('lot_id', '=', $row->id)
                    ->where('statut', '=', 'USED')
                    ->get()->count();

                    return ($row->number - $used).'/'.$row->number;
                }),
        ];
    }

    public function query(): Builder
    {
    	global $delegation_id;
    	$delegation_id = is_null(auth()->user()->agribusiness) ? null : auth()->user()->agribusiness->delegation->id;

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()):

            return Lot::query()
                ->with(['delegation'])
                ->when($this->getFilter('search'), function ($query, $search) {
                    $query->whereHas('delegation', function ($query) use ($search) {
                        $query->where('delegation_name', 'like', '%'.$search.'%');
                    });
                });
        else:

            if (auth()->user()->isDelegation()):
                return Lot::query()
                    ->with('departement')
                    ->whereHas('departement', function ($query) {
                        $query->where('delegation_id', '=', Delegation::find(auth()->user()->delegation_id)->identifier);
                    })
                    ->when($this->getFilter('search'), function ($query, $search) {
                        $query->whereHas('delegation', function ($query) use ($search) {
                            $query->where('delegation_name', 'like', '%'.$search.'%');
                        });
                    });
            else:
                return Lot::query()
                    ->with(['delegation'])
                    ->whereHas('delegation', function ($query) {
                        global $delegation_id;
                        $query->where('delegation_id', '=', $delegation_id);
                    })
                    ->when($this->getFilter('search'), function ($query, $search) {
                        $query->whereHas('delegation', function ($query) use ($search) {
                            $query->where('delegation_name', 'like', '%'.$search.'%');
                        });
                    });
            endif;
        endif;
    }
}
