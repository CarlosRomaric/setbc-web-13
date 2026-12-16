<?php

namespace App\Http\Livewire\Certification;

use App\Models\Certification;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;

/**
 * Liste des certifications — table pilote de la table maison (App\Tables\BaseTable),
 * qui remplace ici rappasoft/laravel-livewire-tables v1.
 *
 * Différences de comportement avec la version rappasoft, voulues :
 *  - la recherche est groupée (« nom OU code OU spéculation ») : avant, les
 *    orWhere non groupés faisaient sauter les filtres de date dès qu'on cherchait ;
 *  - le tri choisi dans l'en-tête s'applique : avant, un orderByDesc('name') figé
 *    passait toujours devant ;
 *  - destroySelected() vérifie le droit « CERTIFICATION SUPPRESSION » : avant,
 *    n'importe quel utilisateur de l'écran pouvait l'appeler depuis le navigateur.
 */
class CertificationTable extends BaseTable
{
    use LivewireAlert;

    protected $listeners = [
        'refreshList' => '$refresh',
        'triggerExport' => 'exportSelected',
    ];

    protected function query(): Builder
    {
        return Certification::query()->with('speculation');
    }

    protected function columns(): array
    {
        return [
            Column::make('Nom', 'name')->sortable(),
            Column::make('Code', 'code'),
            Column::make('Spéculation', 'speculation_id')
                ->format(fn ($value, $column, $row) => optional($row->speculation)->speculation_name ?? ''),
            Column::make('Actions', 'id')
                ->format(fn ($value, $column, $row) => Gate::check('CERTIFICATION EDITION')
                    ? view('backend.certifications.actions', ['nameOne' => 'Modifier', 'row' => $row])
                    : null),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::date('start_date', 'Date de début')
                ->apply(fn (Builder $query, $date) => $query->whereDate('created_at', '>=', $date)),
            Filter::date('end_date', 'Date de fin')
                ->apply(fn (Builder $query, $date) => $query->whereDate('created_at', '<=', $date)),
        ];
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $query->where(function (Builder $query) use ($like) {
            $query->where('name', 'like', $like)
                ->orWhere('code', 'like', $like)
                ->orWhereHas('speculation', fn (Builder $speculation) => $speculation->where('speculation_name', 'like', $like));
        });
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderByDesc('name');
    }

    public function exportSelected(): void
    {
        $filters = $this->activeFilters();

        $this->emit('openModal', 'certification.certification-excel', ['queryCertification' => [
            'ids' => $this->selectedIds(),
            'search' => $this->searchTerm(),
            'start_date' => isset($filters['start_date']) ? $filters['start_date']->format('Y-m-d') : null,
            'end_date' => isset($filters['end_date']) ? $filters['end_date']->format('Y-m-d') : null,
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
        ]]);
    }

    /** Pas proposée dans l'interface (aucune action groupée), mais appelable : donc protégée. */
    public function destroySelected(): void
    {
        abort_unless(Gate::check('CERTIFICATION SUPPRESSION'), 403);

        if (count($this->selectedIds()) === 0) {
            $this->alert('warning', 'Sélectionnez les lignes à supprimer.', [
                'position' => 'top-end',
                'timer' => 3000,
                'toast' => true,
            ]);

            return;
        }

        $this->selectedRowsQuery()->delete();
        $this->resetBulk();
    }
}
