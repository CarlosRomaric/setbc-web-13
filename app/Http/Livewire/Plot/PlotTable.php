<?php

namespace App\Http\Livewire\Plot;

use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Http\Livewire\Farmer\PlotActions;
use App\Models\Plot;
use App\Tables\BaseTable;
use App\Tables\Column;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Maatwebsite\Excel\Facades\Excel;

class PlotTable extends BaseTable
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => '$refresh'];

    public function exportSelected()
    {
        return Excel::download(new ExportExcel($this->query()->get()), 'document-'.date('d-m-Y-H-m').'.xlsx');
    }

    public function destroySelected()
    {
        abort_unless(Gate::allows('PARCELLE SUPPRESSION'), 403);

        if (count($this->selectedIds()) < 1) {
            $this->alert('success', 'Sélectionnez les lignes à supprimer.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
                'text' => '',
                'width' => '300',
            ]);
        } else {
            $this->selectedRowsQuery()->delete();
        }

        $this->resetBulk();
    }

    protected function columns(): array
    {
        return [
            Column::make('Producteur', 'id')
                ->format(fn ($value, $column, $row) => view('backend.plot.name', compact('row')))
                ->sortable(),
            Column::make('Superficie (Ha)', 'area')
                ->sortable(),
            Column::make('Année de création', 'created_year')
                ->sortable(),
            Column::make('Spéculation')
                ->format(fn ($value, $column, $row) => $row->speculation ? $row->speculation->speculation_name : '-'),
            Column::make('Actions')
                ->format(fn ($value, $column, $row) => PlotActions::render($row)),
        ];
    }

    /**
     * Groupé : l'ancienne recherche, faite de orWhere hors groupe, sortait du
     * périmètre retrievingFromFarmer() — une coopérative voyait les parcelles
     * des autres en tapant un terme.
     */
    protected function applySearch(Builder $query, string $like): void
    {
        $query->where(function (Builder $group) use ($like) {
            $group->where('area', 'like', $like)
                ->orWhere('created_year', 'like', $like)
                ->orWhereHas('farmer', function (Builder $farmer) use ($like) {
                    $farmer->where(function (Builder $any) use ($like) {
                        foreach (['identifier', 'lastname', 'firstname', 'civility', 'phone', 'birthday', 'birth_place', 'residence', 'delegation'] as $column) {
                            $any->orWhere($column, 'like', $like);
                        }
                    });
                })
                ->orWhereHas('speculation', fn (Builder $speculation) => $speculation->where('speculation_name', 'like', $like));
        });
    }

    protected function query(): Builder
    {
        return Plot::query()
            ->with('farmer', 'speculation')
            ->retrievingFromFarmer();
    }

    protected function defaultSort(Builder $query): void
    {
        $query->latest('created_at');
    }
}
