<?php

namespace App\Http\Livewire\Rechargement;

use App\Models\Rechargement;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Concerns\FiltresRechargement;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Jantinnerezo\LivewireAlert\LivewireAlert;

/**
 * Rechargements des points de vente de la coopérative connectée.
 *
 * destroySelected() supprimait les rechargements cochés (ou tout identifiant
 * envoyé) sans contrôle de droit et sans bouton : retirée.
 */
class RechargementPosTable extends BaseTable
{
    use LivewireAlert;
    use FiltresRechargement;

    protected $listeners = [
        'refreshList' => '$refresh',
        'getStatus',
        'triggerExport' => 'exportSelected',
    ];

    public function mount()
    {
        $this->marquerRechargementsVus();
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

    /** Valeurs validées seulement : la fenêtre d'export et son job les reprennent telles quelles. */
    public function exportSelected()
    {
        $queryRechargementPos = [
            'search' => $this->searchTerm() ?: null,
            'start_date' => $this->filterValue('start_date'),
            'end_date' => $this->filterValue('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
            'selectedStatus' => is_string($this->selectedStatus) ? $this->selectedStatus : 'tout',
        ];

        $this->emit('openModal', 'rechargement.rechargement-pos-excel', ['queryRechargementPos' => $queryRechargementPos]);
    }

    public function getDataForExcel()
    {
        $data = [];

        foreach ($this->builder()->get() as $row) {
            $data[] = [
                'Intitule' => $row->title,
                'PDV' => $row->user->lastname.' '.$row->user->firstname,
                'Montant (FCFA)' => $row->amount,
                'Date de la Demande' => date('d-m-Y H:i:s', strtotime($row->created_at)),
            ];
        }

        return $data ?: [['Intitule' => '', 'PDV' => '', 'Montant (FCFA)' => '', 'Date de la Demande' => '']];
    }

    protected function columns(): array
    {
        return [
            Column::make('REFERENCE', 'reference')->addClass('w-64'),
            Column::make('Date de la demande', 'created_at')
                ->format(fn ($value, $column, $row) => view('backend.rechargement.date', compact('row')))
                ->sortable(),
            Column::make('MONTANT', 'amount')
                ->format(fn ($value) => format_amount($value).' FCFA')
                ->sortable(),
            Column::make('POINT DE VENTE', 'autor'),
            Column::make('Actions')
                ->format(function ($value, $column, $row) {
                    $nameOne = 'Reclamation';
                    $linkOne = 'rechargement.rechargement-reclamation';
                    $nameTwo = '';
                    $typeRechargement = 'POS';

                    return view('backend.rechargement.actions', compact('nameOne', 'nameTwo', 'linkOne', 'row', 'typeRechargement'));
                }),
        ];
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $this->rechercheRechargement($query, $like, ['reference', 'autor', 'title']);
    }

    protected function query(): Builder
    {
        $agribusinessId = Auth::user()->agribusiness_id;

        $query = Rechargement::query()
            ->where('type', '=', 'POS')
            ->with('user')
            ->whereHas('user', fn (Builder $q) => $q->where('agribusiness_id', '=', $agribusinessId));

        $this->appliquerStatut($query);

        return $query;
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderBy('created_at', 'DESC');
    }
}
