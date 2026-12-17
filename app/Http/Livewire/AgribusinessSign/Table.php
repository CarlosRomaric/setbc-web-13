<?php

namespace App\Http\Livewire\AgribusinessSign;

use App\Models\Agribusiness;
use App\Models\AgribusinessSign;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;

/**
 * Demandes de création de coopérative pas encore validées.
 *
 * L'ancienne destroySelected() supprimait les demandes cochées sans contrôle de
 * droit ; aucun bouton ne l'appelait : elle est retirée.
 */
class Table extends BaseTable
{
    use LivewireAlert;

    protected $listeners = [
        'refreshList'   => '$refresh',
        'triggerExport' => 'exportSelected',
    ];

    /** Valeurs validées seulement : la fenêtre d'export et son job les reprennent telles quelles. */
    public function exportSelected()
    {
        $this->emit('openModal', 'agribusiness-sign.agribusiness-sign-excel', [
            'queryAgribusinessSign' => [
                'userId'     => auth()->id(),
                'search'     => $this->searchTerm() ?: null,
                'start_date' => $this->filterValue('start_date'),
                'end_date'   => $this->filterValue('end_date'),
            ],
        ]);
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

    protected function columns(): array
    {
        return [
            Column::make('Matricule', 'matricule')
                ->sortable()
                ->searchable(),
            Column::make('Sigle', 'sigle')
                ->sortable()
                ->searchable(),
            Column::make('Nom Commerciale', 'name')
                ->searchable()
                ->format(fn ($value, $column, $row) => view('backend.agribusiness-sign.title', compact('row'))),
            Column::make('Contact cooperative', 'phone')
                ->format(function ($value) {
                    $numero = (string) $value;

                    // Sans l'indicatif « 225 », par groupes de deux chiffres.
                    if (substr($numero, 0, 3) === '225') {
                        $numero = substr($numero, 3);
                    }

                    return implode(' ', str_split($numero, 2));
                }),
            Column::make('Manager', 'manager')
                ->format(fn ($value, $column, $row) => $row->managerfistname.' '.$row->managerlastname),
            Column::make('Date de création', 'created_at')
                ->format(fn ($value, $column, $row) => date('d-m-Y', strtotime($row->created_at))),
            Column::make('Status')
                ->format(fn ($value, $column, $row) => Agribusiness::where('reference', $row->matricule)->exists()
                    ? 'Compte validé'
                    : 'Validation PUSH en attente'),
        ];
    }

    /**
     * Les colonnes searchable() plus l'adresse, réunies dans un groupe :
     * l'ancienne recherche, hors groupe, montrait aussi les demandes validées.
     */
    protected function applySearch(Builder $query, string $like): void
    {
        $query->where(fn (Builder $group) => $group
            ->where('name', 'like', $like)
            ->orWhere('matricule', 'like', $like)
            ->orWhere('sigle', 'like', $like)
            ->orWhere('address', 'like', $like));
    }

    protected function query(): Builder
    {
        return AgribusinessSign::query()
            ->whereNotIn('matricule', fn ($query) => $query->select('reference')->from('agribusinesses'));
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderByDesc('created_at');
    }
}
