<?php

namespace App\Http\Livewire\Farmer;

use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Models\Farmer;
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

    public $farmer;

    /** Le producteur est fixé par la page. */
    protected array $locked = ['farmer'];

    public function mount(Farmer $farmer)
    {
        $this->farmer = $farmer;
    }

    protected function bulkActions(): array
    {
        return [
            'exportSelected' => 'Exporter en EXCEL',
        ];
    }

    public function exportSelected()
    {
        return Excel::download(new ExportExcel($this->query()->get()), 'document-'.date('d-m-Y-H-m').'.xlsx');
    }

    public function destroySelected()
    {
        // Sans bouton, mais appelable par un message Livewire : l'ancienne
        // version supprimait sans contrôle de droit.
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
            Column::make('Superficie (Ha)', 'area')
                ->sortable()
                ->searchable(),
            Column::make('Actions', 'id')
                ->format(fn ($value, $column, $row) => PlotActions::render($row)),
        ];
    }

    protected function applySearch(Builder $query, string $like): void
    {
        // Groupé : l'ancien orWhere, hors groupe, sortait du producteur affiché.
        $query->where(fn (Builder $group) => $group
            ->where('area', 'like', $like)
            ->orWhere('created_year', 'like', $like));
    }

    protected function query(): Builder
    {
        return Plot::query()
            ->where('farmer_id', '=', $this->farmer->id)
            ->with('farmer')
            ->retrievingFromFarmer();
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderByDesc('created_at');
    }
}
