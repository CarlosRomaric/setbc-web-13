<?php

namespace App\Http\Livewire\PurchaseContentiouse;

use App\Models\PurchaseContentious;
use App\Models\PurchaseItem;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;

/**
 * Achats contentieux. L'ancienne destroySelected() supprimait dans la table
 * `purchases` les lignes dont l'id était celui d'un contentieux coché, sans
 * contrôle de droit ; aucun bouton ne l'appelait : elle est retirée.
 */
class PurchaseContentiouseTable extends BaseTable
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => '$refresh'];

    protected function bulkActions(): array
    {
        return [
            'exportSelected' => 'Exporter en EXCEL',
        ];
    }

    /** Valeurs validées seulement : la fenêtre d'export et son job les reprennent telles quelles. */
    public function exportSelected()
    {
        $queryPurchaseContentiouse = [
            'ids' => $this->selectedRowsQuery()->pluck('id')->all(),
            'search' => $this->searchTerm() ?: null,
            'start_date' => $this->filterValue('start_date'),
            'end_date' => $this->filterValue('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
        ];

        $this->emit('openModal', 'purchase-contentiouse.purchase-contentiouse-excel', ['queryPurchaseContentiouse' => $queryPurchaseContentiouse]);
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
            Column::make('Scellé', 'code')
                ->sortable()
                ->searchable(),
            Column::make("Date d'achat", 'created_at')
                ->format(fn ($value, $column, $row) => date('d-m-Y H:i:s', strtotime($row->created_at)))
                ->sortable(),
            // L'ancienne version ne renvoyait rien (return manquant) : colonne toujours vide.
            Column::make('Quantité')
                ->format(fn ($value, $column, $row) => optional($this->itemFor($row))->weight),
            Column::make('Délégué')
                ->format(fn ($value, $column, $row) => $row->user->lastname.' '.$row->user->firstname),
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    $item = $this->itemFor($row);

                    if (! Gate::check('ACHAT DETAIL') || $item === null) {
                        return null;
                    }

                    $nameTwo = 'Détail';
                    $linkTwo = route('backend.purchases.show', ['purchase' => $item->purchase_id]);

                    return view('backend.purchase.actions', compact('nameTwo', 'linkTwo', 'row'));
                }),
        ];
    }

    private function itemFor($row): ?PurchaseItem
    {
        return PurchaseItem::where('code', '=', $row->code)->first();
    }

    protected function query(): Builder
    {
        $user = auth()->user();
        $query = PurchaseContentious::query()->with('user');

        if ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
            return $query;
        }

        return $query->whereHas('user', fn (Builder $q) => $q->where('agribusiness_id', '=', $user->agribusiness_id));
    }

    protected function defaultSort(Builder $query): void
    {
        $query->latest('created_at');
    }
}
